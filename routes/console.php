<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('vite:use-build', function () {
    $hot = public_path('hot');
    if (! is_file($hot)) {
        $this->info('Файла public/hot нет — Laravel уже использует сборку из public/build.');

        return self::SUCCESS;
    }
    unlink($hot);
    $this->info('Удалён public/hot. Страницы будут грузить JS/CSS из public/build (выполните npm run build при необходимости).');

    return self::SUCCESS;
})->purpose('Отключить dev-сервер Vite: удалить public/hot, чтобы работала только сборка');
