# Скрипты мониторинга

Все скрипты находятся в папке `scripts/` и используются разделом «Мониторинг» или запускаются вручную.

---

## Нагрузочное тестирование (k6)

Установка (Windows): `winget install GrafanaLabs.k6`. Если команда `k6` не находится, перезапустите терминал или используется `scripts/k6.ps1`.

Сценарии лежат в каталоге **`k6/`** у корня Laravel (`dp_is/k6/`). Перед запуском поднимите приложение (`php artisan serve ...`) и задайте **`BASE_URL`** так же, как **`APP_URL`** в `.env` (хост и порт, с которых вы реально открываете сайт).

| Команда | Описание |
|--------|----------|
| `set BASE_URL=http://127.0.0.1:8000&& npm run k6:smoke` | Смоук: `/up` и главная страница |
| `set BASE_URL=http://127.0.0.1:8000&& npm run k6:monitoring` | Ramping VU на `GET /api/spa/bootstrap?path=/monitoring` |

Для нагрузки **под залогиненным пользователем**: скопируйте из браузера (DevTools → Network → заголовок Cookie для запроса к приложению) и выполните  
`set K6_COOKIE=laravel_session=...; set BASE_URL=...; npm run k6:monitoring`  
либо задайте **`K6_LOGIN`** и **`K6_PASSWORD`** (LDAP), тогда каждый виртуальный пользователь один раз войдёт через форму.

Подробности: `k6/README.md`.

---

## Brother: уровень тонера (веб-интерфейс)

### `get_toner_brother.js` (основной для мониторинга)

Используется в разделе «Мониторинг» при нажатии «Обновить» для устройств Brother.

**Запуск вручную:**
```bash
node get_toner_brother.js <IP> [логин] [пароль]
```
Вывод: одна строка JSON в stdout, например `{"toner": "45%", "pages_printed": 12345}`.

**Зависимости:** в корне проекта выполните `npm install puppeteer`.

---

### `get_tonet_auto.js` (оригинальный скрипт)

Вариант с выводом в формате «Тонер: 45%». Можно вызывать из проекта.

**Запуск:**
```bash
node get_tonet_auto.js <IP> [логин] [пароль]
```
Один запуск, вывод: `Тонер: 45%` или `Тонер: не найден`.

Без аргументов: IP по умолчанию `10.100.3.176`, цикл опроса каждые 5 секунд (как в оригинале).

---

## Xerox: уровень тонера и барабана (SNMP)

### `xerox_snmp.php` (CLI)

Универсальный SNMP-скрипт для Xerox (тонер, барабан, счётчик страниц). Та же логика встроена в приложение (`App\Services\Mon\XeroxSnmpTonerService`) для кнопки «Обновить» в мониторинге.

**Запуск:**
```bash
php scripts/xerox_snmp.php <IP> <тип> [community]
```

**Типы:** `xerox_3345`, `xerox_sc2020`

**Примеры:**
```bash
php scripts/xerox_snmp.php 10.100.2.171 xerox_3345
php scripts/xerox_snmp.php 10.100.2.171 xerox_sc2020 public
```

Требуется расширение PHP **snmp**.

---

## HP DesignJet: чернила и счётчик страниц (SNMP + HTTPS XML)

### `hp_designjet_poll.php` (CLI)

Та же логика, что в `App\Services\Mon\HpDesignJetInkService` для кнопки «Обновить» в мониторинге (модель в учёте должна содержать **DesignJet**).

**Запуск:**
```bash
php scripts/hp_designjet_poll.php <IP> [community] [--json]
```

**Примеры:**
```bash
php scripts/hp_designjet_poll.php 10.100.5.50
php scripts/hp_designjet_poll.php 10.100.5.50 public --json
```

Требуется расширение PHP **snmp** (для счётчика страниц и запасного опроса чернил). Уровень чернил предпочтительно читается из HTTPS XML (`ProductUsageDyn.xml`); при необходимости укажите логин/пароль EWS в карточке устройства.

---

## Canon i-SENSYS MF443dw: тонер и счётчик страниц (SNMP)

### `canon_snmp.php` (CLI)

Логика совпадает с `App\Services\Mon\CanonSnmpTonerService`, которая используется в мониторинге.

**Запуск:**
```bash
php scripts/canon_snmp.php <IP> [community] [--json]
```

**Примеры:**
```bash
php scripts/canon_snmp.php 10.100.2.201
php scripts/canon_snmp.php 10.100.2.201 public --json
```

Модель в учёте должна соответствовать Canon i-SENSYS MF443dw (в названии есть `canon` и `mf443`/`i-sensys`). Опрос выполняется **только по SNMP v1** (`snmpget`/`snmpwalk`).

---

## Использование своего скрипта для Brother

По умолчанию мониторинг вызывает `scripts/get_toner_brother.js`. Чтобы указать другой скрипт, в `.env` задайте:

```
BROTHER_TONER_SCRIPT=путь/к/скрипту.js
```

Скрипт вызывается так: `node <путь> <IP> <логин> <пароль>`.

Поддерживаемый вывод:
- **JSON:** `{"toner": "45%", "pages_printed": 12345}` или `{"toner": null, "error": "..."}` (поле `pages_printed` — при наличии на странице статуса).
- **Текст:** `Тонер: 45%` или `Тонер: не найден`.
