<?php

return [
    /*
    | Уведомления о новых заявках через MAX Bot API (https://dev.max.ru/docs-api).
    | Токен: платформа MAX → Чат-боты → Интеграция → Получить токен.
    | Подписка: старший пишет боту /subscribe <логин> (как в СМиУОТ).
    | Long polling: php artisan max:poll (только если нет активного Webhook).
    */
    'enabled' => (bool) env('MAX_BOT_ENABLED', false),

    'token' => (string) env('MAX_BOT_TOKEN', ''),

    /*
    | Дополнительные MAX user_id вручную (через запятую), если нужно без /subscribe.
    */
    'notify_user_ids' => array_values(array_filter(array_map(
        static fn (string $part): int => (int) trim($part),
        explode(',', (string) env('MAX_NOTIFY_USER_IDS', ''))
    ), static fn (int $id): bool => $id > 0)),

    /** Уведомлять старших с привязкой users.max_user_id (после /subscribe). */
    'notify_subscribed_seniors' => (bool) env('MAX_BOT_NOTIFY_SUBSCRIBED_SENIORS', true),

    /** Команда /subscribe только для пользователей с role=1 (старший). */
    'subscribe_seniors_only' => (bool) env('MAX_BOT_SUBSCRIBE_SENIORS_ONLY', true),

    'api_base' => rtrim((string) env('MAX_BOT_API_BASE', 'https://platform-api.max.ru'), '/'),

    'verify_ssl' => (bool) env('MAX_BOT_VERIFY_SSL', true),

    'connect_timeout' => (int) env('MAX_BOT_CONNECT_TIMEOUT', 3),

    'timeout' => (int) env('MAX_BOT_TIMEOUT', 10),

    'retry_times' => (int) env('MAX_BOT_RETRY_TIMES', 2),

    'retry_sleep_ms' => (int) env('MAX_BOT_RETRY_SLEEP_MS', 300),

    /*
    | Long Polling (GET /updates) — для разработки, не для production.
    */
    'updates_timeout' => (int) env('MAX_BOT_UPDATES_TIMEOUT', 30),

    'updates_limit' => (int) env('MAX_BOT_UPDATES_LIMIT', 100),
];
