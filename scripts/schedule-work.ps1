# Запуск планировщика Laravel: выполняет задачи из расписания (см. bootstrap/app.php — сейчас мониторинг/тонер по cron-времени в APP_TIMEZONE).
# Держите это окно открытым или оформите как службу / задачу Планировщика Windows.
# Требуется PHP в PATH и рабочая директория — корень приложения (папка с artisan).

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $projectRoot
php artisan schedule:work
