<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule): void {
        // Все фоновые задачи планировщика — один раз в сутки в 12:15 (APP_TIMEZONE).
        $schedule->command('monitoring:poll')->dailyAt('12:15');
        $schedule->command('monitoring:toner')->dailyAt('12:15');
        $schedule->command('analytics:collect-toner')->dailyAt('12:15');
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \App\Http\Middleware\ConvertRedirectToJsonForSpa::class,
        ]);
        $middleware->alias([
            'senior' => \App\Http\Middleware\EnsureSenior::class,
            'throttle-non-inertia-refresh' => \App\Http\Middleware\ThrottleNonInertiaPageRefresh::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
