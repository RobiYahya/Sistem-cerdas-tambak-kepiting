# Untuk pengujian lokal. Semua variabel koneksi hanya berlaku di proses ini.
param(
    [Parameter(Mandatory)][ValidateSet('Broker','Simulasi','KirimUji','Web','Terima','Sertifikat','Suhu')][string]$Mode,
    [ipaddress]$IP = '127.0.0.1',
    [ValidatePattern('^AQ-[A-F0-9]{20}$')][string]$Kode
)
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
if (Test-Path "$root/bootstrap/cache/config.php") { throw 'Bersihkan cache konfigurasi Laravel lokal dahulu.' }
$bin = Join-Path $env:ProgramFiles 'mosquitto'
$ipText = $IP.IPAddressToString
if ($ipText -notmatch '^(127\.0\.0\.1$|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)') {
    throw 'Gunakan IPv4 lokal jaringan privat.'
}
$dir = Join-Path $env:LOCALAPPDATA "AquaCrab\mqtt-lab\$ipText"
New-Item -ItemType Directory -Force -Path $dir | Out-Null
Set-Location -LiteralPath $dir

function Invoke-LabOpenSsl {
    & openssl @args
    if ($LASTEXITCODE -ne 0) { throw 'OpenSSL gagal. Periksa berkas sertifikat.' }
}
function New-LabCertificate([string]$name, [string]$purpose) {
    if (Test-Path "$name.crt") { return }
    $ext = @('basicConstraints=critical,CA:FALSE','keyUsage=digitalSignature,keyEncipherment',"extendedKeyUsage=$purpose")
    if ($purpose -eq 'serverAuth') { $ext += "subjectAltName=IP:$ipText,DNS:$ipText" }
    Set-Content "$name.ext" $ext -Encoding ascii
    Invoke-LabOpenSsl req -new -newkey rsa:2048 -nodes -subj "/CN=$name" -keyout "$name.key" -out "$name.csr" -config lab.cnf
    Invoke-LabOpenSsl x509 -req -in "$name.csr" -CA ca.crt -CAkey ca.key -CAcreateserial -days 90 -extfile "$name.ext" -out "$name.crt"
}
if ($Mode -eq 'Broker') {
    Set-Content lab.cnf @('[req]','distinguished_name=dn','[dn]','[ca_ext]','basicConstraints=critical,CA:TRUE','keyUsage=critical,keyCertSign,cRLSign') -Encoding ascii
    if (!(Test-Path ca.crt)) {
        Invoke-LabOpenSsl req -newkey rsa:2048 -nodes -x509 -days 365 -subj /CN=AquaCrab-Lab -keyout ca.key -out ca.crt -config lab.cnf -extensions ca_ext
    }
    New-LabCertificate broker serverAuth
    New-LabCertificate laravel clientAuth
    New-LabCertificate simulator clientAuth
    @(
        'user laravel',
        'topic read crab/+/#',
        'topic read crab-proto/+/telemetry',
        'topic read crab-sim/+/telemetry',

        'user simulator',
        'topic write crab-sim/AQ-UJI/telemetry',

        'pattern write crab/%u/telemetry',
        'pattern write crab-proto/%u/telemetry'
    ) | Set-Content acl.txt -Encoding ascii
    @(
        "listener 8883 $ipText",'allow_anonymous false','require_certificate true',
        'use_identity_as_username true','cafile ca.crt','certfile broker.crt',
        'keyfile broker.key','acl_file acl.txt','persistence false'
    ) | Set-Content mosquitto.conf -Encoding ascii
    Write-Host "Broker uji $ipText port 8883. Tekan Ctrl+C untuk berhenti."
    & "$bin\mosquitto.exe" -c mosquitto.conf -v
    exit $LASTEXITCODE
}
if (!(Test-Path ca.crt)) { throw 'Jalankan Broker dahulu dengan IP yang sama.' }
if ($Mode -eq 'Sertifikat') {
    if (!$Kode) { throw 'Masukkan -Kode dari halaman perangkat.' }
    New-LabCertificate $Kode clientAuth
    $header = @('#pragma once')
    foreach ($entry in @{BROKER_CA_PEM='ca.crt'; DEVICE_CERT_PEM="$Kode.crt"; DEVICE_KEY_PEM="$Kode.key"}.GetEnumerator()) {
        $pem = Get-Content -Raw -LiteralPath $entry.Value
        $header += 'constexpr char ' + $entry.Key + '[] = R"PEM(' + $pem + ')PEM";'
    }
    $header | Set-Content "$Kode.h" -Encoding ascii
    Write-Host "Sertifikat publik untuk website  $dir\$Kode.crt"
    Write-Host "Rahasia untuk firmware saja     $dir\$Kode.h"
    return
}
if ($Mode -eq 'KirimUji') {
    $id = [guid]::NewGuid().ToString('N')
    $sample = @{
        schema_version=1; id=$id; sampled_at=[datetime]::UtcNow.ToString('yyyy-MM-ddTHH:mm:ssZ')
        status='sensor_fault'; readings=@{ph=7.85; kekeruhan=35.60; do=$null; salinitas=$null; suhu=$null; level_air=$null}
        faults=@('salinitas','do','suhu','level_air')
    }
    $sample | ConvertTo-Json -Compress | & "$bin\mosquitto_pub.exe" -h $ipText -p 8883 --cafile ca.crt --cert simulator.crt --key simulator.key -t crab-sim/AQ-UJI/telemetry -q 1 -s
    if ($LASTEXITCODE -ne 0) { throw 'Pengiriman uji gagal.' }
    Set-Location -LiteralPath $root
    Start-Sleep -Seconds 2
    php artisan tinker --execute="dump(DB::table('six_sensor_frames')->where('source','simulation')->where('message_id','$id')->value('readings'));"
    return
}
Set-Location -LiteralPath $root
$env:MQTT_ACTUATION_ENABLED='false'
$env:MQTT_PUBLISH_ENABLED='false'
$env:ALERT_DISPATCH_ENABLED='false'
if ($Mode -eq 'Web') {
    if ($ipText -eq '127.0.0.1') { throw 'Gunakan -IP dengan IPv4 Wi-Fi laptop untuk ESP32.' }
    $env:AQUACRAB_DEVICE_BROKER_HOST=$ipText
    $env:AQUACRAB_DEVICE_BROKER_PORT='8883'
    $env:AQUACRAB_DEVICE_MQTT_TLS='true'
    $env:AQUACRAB_DEVICE_CLIENT_CA_FILE="$dir\ca.crt"
    php artisan serve --host=127.0.0.1 --port=8011 --no-reload
    return
}
$env:MQTT_BROKER_HOST=$ipText
$env:MQTT_BROKER_PORT='8883'
$env:MQTT_TLS_ENABLED='true'
$env:MQTT_CA_FILE="$dir\ca.crt"
$env:MQTT_CLIENT_CERT_FILE="$dir\laravel.crt"
$env:MQTT_CLIENT_KEY_FILE="$dir\laravel.key"
$env:MQTT_USERNAME='(null)'
$env:MQTT_PASSWORD='(null)'
$env:MQTT_CLIENT_KEY_PASSPHRASE='(null)'
if ($Mode -eq 'Simulasi') {
    php artisan mqtt:subscribe --six-sensor --simulation
} elseif ($Mode -eq 'Suhu') {
    php artisan mqtt:subscribe --managed-prototype
} else {
    $env:AQUACRAB_SIX_SENSOR_ENABLED='true'
    php artisan mqtt:subscribe --six-sensor
}
