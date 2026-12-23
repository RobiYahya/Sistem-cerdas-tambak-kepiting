$script:Root = Split-Path -Parent $PSScriptRoot
$script:Runtime = Join-Path $Root 'storage/app/dev-runtime'
$script:StateFile = Join-Path $Runtime 'processes.json'

function Get-OwnedProcesses {
    if (Test-Path -LiteralPath $StateFile) {
        $saved = Get-Content -LiteralPath $StateFile -Raw | ConvertFrom-Json
        foreach ($entry in $saved) {
            if ($entry.id -and $entry.started) { $entry }
        }
    }
}

function Get-TrackedProcess($Entry) {
    $process = Get-Process -Id $Entry.id -ErrorAction SilentlyContinue
    if ($process -and $process.StartTime -and $process.StartTime.ToUniversalTime().ToString('o') -eq $Entry.started) {
        $process
    }
}

function Test-ListenPort([string]$Address, [int]$Port) {
    $endpoint = [regex]::Escape("${Address}:$Port")
    @(netstat.exe -ano -p tcp | Select-String "\s$endpoint\s+\S+\s+LISTENING\s+\d+").Count -gt 0
}

function Lock-DevRuntime {
    New-Item -ItemType Directory -Path $Runtime -Force | Out-Null
    try {
        [IO.File]::Open((Join-Path $Runtime 'processes.lock'), 'OpenOrCreate', 'ReadWrite', 'None')
    } catch {
        throw 'Startup atau shutdown AquaCrab sedang berjalan.'
    }
}
