# Нагрузочное тестирование (k6)

## Установка

- **Windows:** `winget install GrafanaLabs.k6`
- После установки при необходимости **перезапустите терминал**, чтобы в PATH появился `k6`. Иначе `npm run k6:*` всё равно вызывает `scripts/k6.ps1`, который ищет `k6.exe` в `Program Files`.

## Общие переменные

| Переменная | Назначение |
|------------|------------|
| `BASE_URL` | Базовый URL приложения **без** завершающего `/`. Должен совпадать с тем, как вы открываете сайт в браузере (как `APP_URL`). Пример: `http://10.100.3.197:8000` |

## Сценарии

### `public_smoke.js`

Небольшая постоянная нагрузка на `GET /up` и `GET /` (без авторизации).

```powershell
$env:BASE_URL = "http://127.0.0.1:8000"
npm run k6:smoke
```

### `monitoring_bootstrap.js`

Ramping VU на эндпоинт **`/api/spa/bootstrap?path=/monitoring`** (аналог идеи теста FUNC-POS-LOAD-01).

Без куки и без логина Laravel отвечает JSON страницы входа — полезно как стресс фронта маршрута без полной выдачи мониторинга.

| Переменная | Назначение |
|------------|------------|
| `K6_COOKIE` | Необязательно. Полная строка заголовка `Cookie` из браузера после входа (включая `laravel_session` и при необходимости `XSRF-TOKEN`). |
| `K6_LOGIN` / `K6_PASSWORD` | Необязательно. Учётные данные LDAP: каждый VU один раз выполняет вход и дальше ходит с cookie jar. |

Пример с кукой из браузера (PowerShell):

```powershell
$env:BASE_URL = "http://10.100.3.197:8000"
$env:K6_COOKIE = "laravel_session=...; XSRF-TOKEN=..."
npm run k6:monitoring
```

Прямой вызов k6:

```powershell
& "$env:ProgramFiles\k6\k6.exe" run --env BASE_URL=http://127.0.0.1:8000 ./k6/monitoring_bootstrap.js
```

## Отчёт и пороги

По умолчанию в консоли выводится сводка (RPS, p95, ошибки). Для HTML-отчёта можно использовать встроенный обработчик k6 или Grafana Cloud — см. [документацию k6](https://grafana.com/docs/k6/latest/results-output/).

Пороги (`thresholds`) в скриптах при необходимости ослабьте под вашу среду (медленный ПК, сеть).
