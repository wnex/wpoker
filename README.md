# Planning Poker (wPoker)

Сервис для планирования спринтов: комнаты, задачи, голосование картами, чат.
Сайт: [poker.wnex.ru](https://poker.wnex.ru). Автор Dmitriy Tyugaev.

## Стек

| | |
|---|---|
| PHP | 8.5 |
| Laravel | 13 |
| База | MySQL / MariaDB |
| Фронтенд | Vue 2 + Vite + Bootstrap 5 |
| WebSocket | workerman / GatewayWorker (порт 3000) |
| Админка | Laravel Orchid (`/admin`) |

## Быстрый запуск (Docker)

```bash
cp .env.example .env
docker compose up -d --build
```

- сайт: http://localhost:8080
- админка: http://localhost:8080/admin (первого пользователя создать командой
  `docker compose exec app php artisan orchid:admin`)
- WebSocket: ws://localhost:3000

`docker compose` сам поднимает PHP-FPM, nginx, MariaDB и шлюз воркеров.
При первом старте entrypoint ставит зависимости, генерирует `APP_KEY`,
прогоняет миграции и кеширует конфиг/маршруты/шаблоны — руками ничего
настраивать не нужно. Данные БД лежат в томе `dbdata`.

Кеш конфига означает, что после правки `.env` контейнер нужно перезапустить
(`docker compose restart app`), иначе значения останутся старыми. После правки
шаблонов — `docker compose exec app php artisan view:clear`.

Пересборка после смены зависимостей:

```bash
docker compose build --build-arg UID=$(id -u) --build-arg GID=$(id -g) app socket
docker compose up -d
```

Сборка фронтенда для разработки (Vite с hot-reload):

```bash
docker compose --profile dev up vite
```

В продакшене Vite не нужен: собранные файлы лежат в `public/build`.

## Прод через Docker

Прод — это та же база плюс надстройка `docker-compose.prod.yml`:

```bash
cp .env.example .env      # и заполнить под прод
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```

Что добавляет надстройка:

| | локально (dev) | прод |
|---|---|---|
| перезапуск | вручную | `restart: always` — поднимется после падения и перезагрузки |
| opcache | проверяет mtime (правки видны через 2 с) | `validate_timestamps=0` — код считается неизменным |
| кеши | конфиг и маршруты; шаблоны — если кеша нет | `php artisan optimize` при каждом старте (конфиг + маршруты + шаблоны) |
| composer | с dev-пакетами | `--no-dev` |

Порты в `.env`: `HTTP_PORT=80`, `SOCKET_PORT=3000`. Если перед приложением
стоит внешний reverse proxy — оставить `HTTP_PORT=8080` и направить прокси туда.

После обновления кода на сервере:

```bash
git pull
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
# шлюз читает карту событий и маршрутов ОДИН раз при старте, поэтому его
# надо перезапускать ПОСЛЕ того, как app соберёт кеши
docker compose -f docker-compose.yml -f docker-compose.prod.yml restart socket
```

`optimize` выполняется в entrypoint контейнера `app`, поэтому кеши пересобираются
сами. Но `socket` — долгоживущий процесс: он загружает `bootstrap/cache/events.php`
и `routes-v7.php` в момент старта. Если `up -d` поднимает оба контейнера сразу,
шлюз успевает прочитать кеш до того, как `app` его перезапишет, и продолжает
работать со старой картой событий — новое socket-событие молча перестаёт
срабатывать (клиент шлёт запрос, сервер не отвечает, в логах пусто).
Перезапуск `socket` после `app` это лечит; порядок команд выше — обязателен.

## Запуск без Docker (LXC / VPS)

Нужны `php8.5-fpm`, `nginx`, `mariadb-server` и расширения
`pdo_mysql mbstring bcmath zip xml curl intl opcache`.

```bash
cp .env.example .env          # DB_HOST=127.0.0.1
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan storage:link
```

Корень сайта в nginx — `public/`, PHP через `unix:/run/php/php8.5-fpm.sock`.

Шлюз WebSocket — отдельной службой systemd:

```ini
[Service]
User=www-data
WorkingDirectory=/var/www/wpoker
ExecStart=/usr/bin/php8.5 /var/www/wpoker/artisan workman start
Restart=always
```

## Переменные окружения

| Переменная | Что делает |
|---|---|
| `APP_SOCKET` | адрес шлюза **без порта**, например `ws://localhost` или `wss://poker.wnex.ru` |
| `APP_SOCKET_PORT` | порт шлюза (по умолчанию 3000); blade склеивает `host:port` |
| `WEBSOCKET_TLS` | `true` — шлюз сам поднимает TLS (`ssl/cert.pem`, `ssl/privkey.pem`); `false` — обычный ws, TLS на reverse proxy |
| `RECAPTCHA_ENABLED` | включает проверку reCAPTCHA v3 |
| `RECAPTCHA_V3_SITE_KEY` / `_SECRET_KEY` | ключи reCAPTCHA (site key также зашит в бандл, см. `resources/js/pages/Home.vue`) |
| `HTTP_PORT`, `SOCKET_PORT`, `VITE_PORT` | внешние порты docker-стека |

## За reverse proxy

Если сайт стоит за прокси с HTTPS (Nginx Proxy Manager и подобное), то:

- `APP_URL` — публичный https-адрес;
- `APP_SOCKET` — `wss://<домен>` без порта, `APP_SOCKET_PORT=443`;
- на прокси WebSocket-трафик должен уходить на `:3000` либо сам LXC
  должен принимать апгрейд на 443 и проксировать его в шлюз.

## Полезные команды

```bash
php artisan orchid:admin          # создать администратора
php artisan workman start         # запустить шлюз вручную
php artisan migrate --force       # миграции
php artisan optimize:clear        # сбросить кеши конфига/маршрутов/вью
vendor/bin/phpunit                # тесты
```

## Документация проекта

Этот файл — про эксплуатацию и развёртывание. Архитектура, подсистемы, сценарии и известные проблемы описаны отдельно:

- `AGENTS.md` — точка входа для AI-агентов: ограничения проекта, навигация, проверенные команды;
- `docs/README.md` — указатель по всей документации;
- `docs/ARCHITECTURE.md`, `docs/architecture/` — как устроено приложение и что вокруг него;
- `docs/modules/`, `docs/workflows/` — подсистемы и основные сценарии;
- `docs/decisions/` — принятые решения (ADR) и их последствия;
- `docs/TECHNICAL_DEBT.md` — известные проблемы, риски и открытые вопросы;
- `.agents/rules/` — инженерные правила и правила сопровождения документации.

## Лицензия

MIT.
