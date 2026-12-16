<?php

return [
    /*
    | Входящая интеграция заявок (внешняя система -> наша).
    | Токен принимается в Authorization: Bearer <token>.
    */
    'requests_incoming_token' => (string) env('EXTERNAL_REQUESTS_TOKEN', ''),

    /*
    | Чтение данных заявки из внешней системы (на просмотре карточки).
    | Поддерживается шаблон URL с {id}, например:
    | https://ext.local/api/requests/{id}
    */
    'fetch_request_url' => (string) env('EXTERNAL_REQUESTS_FETCH_URL', ''),
    'fetch_request_token' => (string) env('EXTERNAL_REQUESTS_FETCH_TOKEN', ''),
    'fetch_request_connect_timeout' => (int) env('EXTERNAL_REQUESTS_FETCH_CONNECT_TIMEOUT', 3),
    'fetch_request_timeout' => (int) env('EXTERNAL_REQUESTS_FETCH_TIMEOUT', 6),

    /*
    | Исходящая отправка статусов в внешнюю систему.
    */
    'outgoing_status_url' => (string) env('EXTERNAL_REQUESTS_OUTGOING_STATUS_URL', ''),
    'outgoing_token' => (string) env('EXTERNAL_REQUESTS_OUTGOING_TOKEN', ''),
    'outgoing_connect_timeout' => (int) env('EXTERNAL_REQUESTS_OUTGOING_CONNECT_TIMEOUT', 3),
    'outgoing_timeout' => (int) env('EXTERNAL_REQUESTS_OUTGOING_TIMEOUT', 10),
    'outgoing_retry_times' => (int) env('EXTERNAL_REQUESTS_OUTGOING_RETRY_TIMES', 2),
    'outgoing_retry_sleep_ms' => (int) env('EXTERNAL_REQUESTS_OUTGOING_RETRY_SLEEP_MS', 300),

    /*
    | Входящая интеграция статусов (callback от внешней системы в нашу).
    | Разрешены заголовки:
    | - X-Integration-Token: <token>
    | - Authorization: Bearer <token>
    */
    'incoming_token' => (string) env('EXTERNAL_REQUESTS_INCOMING_TOKEN', ''),
];
