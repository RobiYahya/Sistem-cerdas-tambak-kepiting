$ErrorActionPreference = 'Stop'
. "$PSScriptRoot/dev-runtime.ps1"
$lock = Lock-DevRuntime

try {
    $remaining = @()
    foreach ($entry in (Get-OwnedProcesses)) {
        $process = Get-TrackedProcess $entry
        if (!$process) { continue }
        try {
            & taskkill.exe /PID $process.Id /F | Out-Null
            if ($LASTEXITCODE -ne 0) { throw "Proses $($process.Id) belum berhenti." }
            Write-Host "$($entry.name) dihentikan."
        } catch {
            $remaining += $entry
            Write-Warning "Gagal menghentikan $($entry.name) (PID $($entry.id))."
        }
    }
    ConvertTo-Json -InputObject $remaining | Set-Content -LiteralPath $StateFile -Encoding utf8
    if ($remaining.Count -gt 0) { exit 1 }
} finally {
    $lock.Dispose()
}
