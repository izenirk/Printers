<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class BrotherTonerCommand extends Command
{
    protected $signature = 'device:toner-brother
                            {ip : IP-адрес принтера Brother}
                            {--username= : Логин веб-интерфейса}
                            {--password= : Пароль}';

    protected $description = 'Проверить уровень тонера Brother (запуск скрипта Node/Puppeteer). Для отладки.';

    public function handle(): int
    {
        $ip = $this->argument('ip');
        $username = $this->option('username') ?? '';
        $password = $this->option('password') ?? '';

        $scriptPath = config('services.brother_toner_script') ?: base_path('scripts/get_toner_brother.js');
        if (! is_file($scriptPath)) {
            $this->error('Скрипт не найден: ' . $scriptPath);
            return self::FAILURE;
        }

        $this->info('Запуск: node ' . basename($scriptPath) . ' ' . $ip . ' ...');
        $this->line('Рабочая директория: ' . base_path());

        $process = new Process(
            ['node', $scriptPath, $ip, $username, $password],
            base_path(),
            null,
            null,
            30
        );
        $process->setTimeout(30);
        $process->run();

        $stdout = trim($process->getOutput());
        $stderr = trim($process->getErrorOutput());

        if ($stderr !== '') {
            $this->warn('Stderr:');
            $this->line($stderr);
        }

        if ($stdout !== '') {
            $this->info('Stdout: ' . $stdout);
            $data = @json_decode($stdout, true);
            if (is_array($data)) {
                $this->newLine();
                if (isset($data['toner'])) {
                    $this->info('Уровень тонера: ' . ($data['toner'] ?? $data['error'] ?? '—'));
                }
                if (isset($data['pages_printed']) && $data['pages_printed'] !== null) {
                    $this->info('Напечатано страниц: ' . number_format((int) $data['pages_printed'], 0, '', ' '));
                }
            }
        } else {
            $this->error('Скрипт не вывел данные. Код выхода: ' . $process->getExitCode());
            return self::FAILURE;
        }

        return $process->isSuccessful() ? self::SUCCESS : self::FAILURE;
    }
}
