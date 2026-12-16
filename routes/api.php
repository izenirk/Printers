<?php

/*
| API для внешних систем: вебхук создания заявок, приём и обновление статусов внешних запросов мониторинга.
| Префикс /api задаётся в bootstrap приложения (RouteServiceProvider и т.п.).
*/

use App\Http\Controllers\Api\ApplicationWebhookController;
use App\Http\Controllers\Api\ExternalRequestInboundController;
use App\Http\Controllers\Api\ExternalRequestStatusController;
use Illuminate\Support\Facades\Route;

//Route::post('/webhook/applications', [ApplicationWebhookController::class, 'store'])
//    ->name('api.webhook.applications.store');
//
//Route::post('/integrations/external-requests', [ExternalRequestInboundController::class, 'store'])
//    ->name('api.integrations.external-requests.store');
//
//Route::post('/integrations/external-requests/status', [ExternalRequestStatusController::class, 'store'])
//    ->name('api.integrations.external-requests.status');
