param([int]$WebPort = 8010)
. "$PSScriptRoot/dev-runtime.ps1"

Write-Host 'Alamat adapter'
ipconfig.exe | Select-String 'IPv4 Address|Default Gateway'
Write-Host 'Perangkat serial'
pnputil.exe /enum-devices /connected /class Ports | Select-String 'CH340|COM[0-9]+'
Write-Host 'Port aktif'
netstat.exe -ano -p tcp | Select-String ":(1883|1884|3306|$WebPort|5173)\s.*LISTENING"
Write-Host 'Proses yang dikelola AquaCrab'
foreach ($entry in (Get-OwnedProcesses)) {
    $process = Get-TrackedProcess $entry
    if ($process) { Write-Host "$($entry.name) berjalan (PID $($process.Id))." }
    else { Write-Host "$($entry.name) berhenti." }
}
try {
    $health = Invoke-WebRequest -UseBasicParsing -TimeoutSec 3 "http://127.0.0.1:$WebPort/up"
    Write-Host "Laravel health HTTP $($health.StatusCode)."
} catch {
    Write-Host 'Laravel health belum tersedia.'
}
try {
    $ready = Invoke-WebRequest -UseBasicParsing -TimeoutSec 3 "http://127.0.0.1:$WebPort/ready"
    Write-Host "MySQL readiness HTTP $($ready.StatusCode)."
} catch {
    Write-Host 'MySQL atau skema aplikasi belum siap.'
}
Write-Host "Log $Runtime"
