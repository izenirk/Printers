@echo off
chcp 65001 >nul
cd /d "%~dp0\.."
echo Планировщик Laravel: опрос устройств и прочие задачи по расписанию.
echo Закройте окно, чтобы остановить.
php artisan schedule:work
