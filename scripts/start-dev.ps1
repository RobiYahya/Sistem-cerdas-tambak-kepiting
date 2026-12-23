param(
    [string]$LanIp,
    [string]$BrokerDirectory = 'D:/pbl-mqtt',
    [int]$WebPort = 8010,
    [switch]$Vite
)

$ErrorActionPreference = 'Stop'
. "$PSScriptRoot/dev-runtime.ps1"
$lock = Lock-DevRuntime

function Start-DevProcess([string]$Name, [string]$Executable, [string[]]$Arguments, [string]$WorkingDirectory = $Root) {
    if ($owned | Where-Object { $_.name -eq $Name }) {
        Write-Host "$Name sudah berjalan."
        return
    }

    $process = Start-Process -FilePath $Executable -ArgumentList $Arguments -WorkingDirectory $WorkingDirectory -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $Runtime "$Name.log") -RedirectStandardError (Join-Path $Runtime "$Name.error.log")
    $script:owned += [pscustomobject]@{ name = $Name; id = $process.Id; started = $process.StartTime.ToUniversalTime().ToString('o') }
    ConvertTo-Json -InputObject @($owned) | Set-Content -LiteralPath $StateFile -Encoding utf8
    Write-Host "$Name dimulai (PID $($process.Id))."
}

function Wait-DevPort([string]$Address, [int]$Port) {
    for ($attempt = 0; $attempt -lt 20; $attempt++) {
        if (Test-ListenPort $Address $Port) { return }
        Start-Sleep -Milliseconds 250
    }
    throw "$Address port $Port belum siap. Periksa log di $Runtime."
}

function Start-LocalMySql {
    $settings = @{}
    foreach ($line in Get-Content -LiteralPath (Join-Path $Root '.env')) {
        if ($line -match '^\s*(DB_HOST|DB_PORT)\s*=\s*([^#]*)') {
            $settings[$matches[1]] = $matches[2].Trim().Trim('"', "'")
        }
    }
    $hostName = if ($env:DB_HOST) { $env:DB_HOST } else { $settings['DB_HOST'] }
    $databasePort = if ($env:DB_PORT) { [int]$env:DB_PORT } else { [int]$settings['DB_PORT'] }
    $localMySqlIsListening = (Test-ListenPort '127.0.0.1' 3306) -or (Test-ListenPort '0.0.0.0' 3306)
    if ($hostName -notin @('127.0.0.1', 'localhost') -or $databasePort -ne 3306 -or $localMySqlIsListening) {
        return
    }

    $mysql = Get-Command mysqld.exe -ErrorAction SilentlyContinue
    $data = 'C:/laragon/data/mysql-8.4'
    if (!$mysql -or !(Test-Path -LiteralPath (Join-Path $data 'mysql') -PathType Container)) {
        throw 'Jalankan layanan MySQL yang sudah dikonfigurasi sebelum memulai AquaCrab.'
    }
    $defaults = Join-Path (Split-Path -Parent (Split-Path -Parent $mysql.Source)) 'my.ini'
    if (!(Test-Path -LiteralPath $defaults -PathType Leaf)) {
        throw 'File konfigurasi MySQL Laragon tidak ditemukan.'
    }

    $mysqlArguments = @("--defaults-file=`"$defaults`"", "--datadir=`"$data`"", '--bind-address=127.0.0.1', '--port=3306')
    Start-Process -FilePath $mysql.Source -ArgumentList $mysqlArguments -WindowStyle Hidden
    Wait-DevPort '127.0.0.1' 3306
    Write-Host 'MySQL Laragon siap.'
}

$location = Get-Location
try {
    Set-Location -LiteralPath $Root
    $owned = @(Get-OwnedProcesses | Where-Object { Get-TrackedProcess $_ })
    $php = (Get-Command php.exe).Source
    $broker = 'C:/Program Files/mosquitto/mosquitto.exe'
    Start-LocalMySql

    if (!$LanIp) {
        $network = Get-NetIPConfiguration -ErrorAction Stop |
            Where-Object { $_.IPv4DefaultGateway -and $_.IPv4Address } |
            Sort-Object { if ($_.InterfaceAlias -match 'Wi-?Fi|Wireless|WLAN') { 0 } else { 1 } } |
            Select-Object -First 1
        $LanIp = $network.IPv4Address | Select-Object -First 1 -ExpandProperty IPAddress
    }
    if ($LanIp -notmatch '^\d{1,3}(\.\d{1,3}){3}$') {
        throw 'Alamat LAN IPv4 belum terdeteksi. Gunakan -LanIp dengan IP adapter yang terhubung.'
    }

    Write-Host "IP LAN untuk ESP32 $LanIp"
    $lanListening = (Test-ListenPort $LanIp 1883) -or (Test-ListenPort '0.0.0.0' 1883)
    $loopbackListening = Test-ListenPort '127.0.0.1' 1884
    $brokerPort = 1884

    if (!$loopbackListening -and $lanListening) {
        $brokerPort = 1883
        if (!(Test-ListenPort '127.0.0.1' 1883) -and !(Test-ListenPort '0.0.0.0' 1883)) {
            throw 'Port LAN 1883 sudah dipakai tetapi akses broker loopback belum tersedia.'
        }
    } elseif (!$loopbackListening -and !$lanListening) {
        $passwordFile = Join-Path $BrokerDirectory 'mosquitto.dev.local.passwd'
        if (!(Test-Path -LiteralPath $passwordFile)) {
            throw "File hash pengembangan belum ada di $passwordFile."
        }
        $passwordFile = $passwordFile.Replace('\','/')
        $brokerConfig = Join-Path $Runtime 'mosquitto.conf'
        @("listener 1883 $LanIp", 'listener 1884 127.0.0.1', 'allow_anonymous false', "password_file $passwordFile") |
            Set-Content -LiteralPath $brokerConfig -Encoding ascii
        Start-DevProcess 'broker' $broker @('-c', ('"{0}"' -f $brokerConfig))
        Wait-DevPort '127.0.0.1' 1884
        Wait-DevPort $LanIp 1883
    } elseif (!$lanListening) {
        throw 'Port loopback 1884 sudah dipakai tetapi listener LAN 1883 belum tersedia.'
    }

    $env:APP_ENV = 'local'
    $env:MQTT_BROKER_HOST = '127.0.0.1'
    $env:MQTT_BROKER_PORT = "$brokerPort"
    $env:MQTT_TLS_ENABLED = 'false'
    $env:AQUACRAB_PROTOTYPE_ENABLED = 'true'
    $env:AQUACRAB_SIX_SENSOR_ENABLED = 'false'
    $env:MQTT_PUBLISH_ENABLED = 'false'
    $env:MQTT_ACTUATION_ENABLED = 'false'
    $env:ALERT_DISPATCH_ENABLED = 'false'

    if (Test-Path -LiteralPath (Join-Path $Root 'bootstrap/cache/config.php')) {
        throw 'Konfigurasi Laravel masih dicache. Bersihkan cache konfigurasi sebelum menyalakan profil prototipe.'
    }

    & $php artisan migrate --no-interaction
    if ($LASTEXITCODE -ne 0) { throw 'Migrasi MySQL gagal.' }

    $externalSubscriber = Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" -ErrorAction SilentlyContinue |
        Where-Object { $_.CommandLine -match '\bartisan\b.*\bmqtt:subscribe\b' -and $_.CommandLine -notmatch '--simulation' }
    if (!$externalSubscriber -or ($owned | Where-Object name -eq 'subscriber')) {
        Start-DevProcess 'subscriber' $php @('artisan','mqtt:subscribe','--no-interaction')
    } else {
        Write-Host 'Subscriber eksternal terdeteksi.'
    }

    Start-DevProcess 'queue' $php @('artisan','queue:work','--sleep=2','--tries=3','--no-interaction')
    Start-DevProcess 'schedule' $php @('artisan','schedule:work','--no-interaction')

    if (!(Test-ListenPort '127.0.0.1' $WebPort)) {
        $router = Join-Path $Root 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
        Start-DevProcess 'web' $php @('-S', "127.0.0.1:$WebPort", ('"{0}"' -f $router)) (Join-Path $Root 'public')
        Wait-DevPort '127.0.0.1' $WebPort
    } else {
        Write-Host "Port web $WebPort sudah aktif."
    }
    if ($Vite -and !(Test-ListenPort '127.0.0.1' 5173)) {
        $node = (Get-Command node.exe).Source
        $viteEntrypoint = Join-Path $Root 'node_modules/vite/bin/vite.js'
        if (!(Test-Path -LiteralPath $viteEntrypoint)) { throw 'Dependensi Vite belum terpasang. Jalankan npm ci.' }
        Start-DevProcess 'vite' $node @(('"{0}"' -f $viteEntrypoint), '--host', '127.0.0.1', '--port', '5173', '--strictPort')
        Wait-DevPort '127.0.0.1' 5173
    }

    Write-Host "Dashboard http://127.0.0.1:$WebPort"
    Write-Host "Log $Runtime"
} finally {
    Set-Location -LiteralPath $location.Path
    $lock.Dispose()
}
