# Запуск k6: подхватывает стандартную установку winget (PATH часто обновляется после перезапуска терминала).
$ErrorActionPreference = 'Stop'
$k6 = $null
if (Get-Command k6 -ErrorAction SilentlyContinue) {
    $k6 = 'k6'
} elseif (Test-Path "${env:ProgramFiles}\k6\k6.exe") {
    $k6 = "${env:ProgramFiles}\k6\k6.exe"
} else {
    Write-Error "k6 не найден. Установите: winget install GrafanaLabs.k6"
}
& $k6 @args
