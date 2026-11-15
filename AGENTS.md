# Planning Poker (wPoker) — инструкции для AI-агентов

Сервис планирования спринтов: комнаты, задачи, голосование картами, чат; реальное время через WebSocket.
Прод: https://poker.wnex.ru. Автор: Dmitriy Tyugaev (wNex). Лицензия MIT.

Этот файл — точка входа для агентов и намеренно короткий. Подробности — в `docs/`, правила работы — в `.agents/rules/`.

## Стек (проверено в работающем контейнере 2026-11-15)

| Слой | Что используется |
|---|---|
| Backend | PHP 8.5.12, Laravel 13.42.0, composer 2.10 |
| БД | MySQL / MariaDB 11.4; таблицы `rooms`, `tasks`, `connections` + таблицы Orchid |
| Real-time | workerman / gateway-worker: отдельный процесс `php artisan workman start`, WebSocket-порт 3000 |
| Frontend | Vue 2.7 + Vue Router 3, Vite 5, Bootstrap 5.3; сборка в `public/build` (лежит в git) |
| Админка | Laravel Orchid, `/admin` — единственная часть с настоящей аутентификацией |
| Окружение | Docker (`docker-compose.yml`, прод-надстройка `docker-compose.prod.yml`) либо LXC/VPS без docker |

## Жёсткие ограничения проекта (учитывать всегда)

1. **Игровая логика идёт только через WebSocket.** HTTP API для неё нет: `routes/api.php` пуст, `routes/web.php` отдаёт SPA-шелл и переключение языка. Новое игровое действие — это новое socket-сообщение и слушатель, а не HTTP-роут.
2. **Имена socket-действий — контракт между бэкендом и фронтендом.** Регистрация: `routes/socket.php` (запросы) и `app/Providers/EventServiceProvider.php` (события); клиент: `resources/js/modules/Socket.ts`, `resources/js/pages/*`, `resources/js/components/*`. Ни одна сторона не валидирует схему, поэтому переименование action без синхронной правки клиента ломает прод молча.
3. **Прод — Linux, и код это предполагает**: `file_get_contents('/proc/sys/kernel/random/uuid')` в `app/Models/Rooms.php` и `app/Http/Middleware/UuidCookieCreate.php`. На Windows-хосте вне docker это даёт пустой `hash`/`uid`. Не заменяй на «кросс-платформенный» вариант без согласования.
4. **Секреты только в `.env`** (`APP_KEY`, `RECAPTCHA_V3_SECRET_KEY`, пароли БД). В репозиторий и в документацию они не попадают.
5. **Админка и игровая часть — разные модели доступа.** Игровые действия аутентификации не имеют (см. `docs/decisions/ADR-0005-uid-cookie-identity.md`), `uid` и имя приходят от клиента. Не считать это недосмотром и не «чинить» попутно.
6. **Кеши.** Конфиг и маршруты кешируются при старте контейнера: после правки `.env` нужен `docker compose restart app`; после правки blade — `php artisan view:clear`. В проде `php artisan optimize` выполняется при каждом старте.

## Перед изменением кода

1. Определи подсистему и прочитай её документ (таблица ниже).
2. Проверь применимые ADR в `docs/decisions/`.
3. Прочитай `.agents/rules/engineering.md` — он обязателен для любой правки кода.
4. Не читай проект целиком: иди от документа к коду по указанным путям.

| Что меняешь | Что читать сначала |
|---|---|
| Шлюз, шина сообщений, слушатели сокетов | `docs/modules/realtime-gateway.md` |
| Комнаты, задачи, голосование, репозитории, модели | `docs/modules/rooms-tasks.md` |
| Vue-страницы, компоненты, `Socket.ts` | `docs/modules/frontend-spa.md` |
| Тексты и языки интерфейса | `docs/modules/i18n.md` |
| Админка Orchid | `docs/modules/admin-orchid.md` |
| Общая картина, границы подсистем | `docs/ARCHITECTURE.md`, `docs/architecture/components.md` |
| Внешние системы, интеграции, окружение | `docs/architecture/system-context.md` |
| Сценарии «вход в комнату», «голосование» | `docs/workflows/` |
| Известные проблемы и риски | `docs/TECHNICAL_DEBT.md` |
| Развёртывание, порты, прод, LXC | `README.md` |

Полный указатель по документации — `docs/README.md`.

## После изменения кода

Прочитай `.agents/rules/documentation.md`. Коротко: обновляй только те документы, чьё содержание реально изменилось — архитектуру, ответственность компонентов, контракт сообщений, потоки данных, ограничения, принятые решения. Тривиальные правки документацию не трогают.

## Команды (проверено в этом окружении)

Стек поднят: `docker compose ps` → `wpoker-app-1` (healthy), `wpoker-web-1`, `wpoker-socket-1`, `wpoker-scheduler-1`, `wpoker-db-1`.

```bash
# Тесты. Unit-набор безопасен (моки). Feature-тест ExampleTest помечен RefreshDatabase —
# не запускай его на живой базе: он прогонит миграции и потеряет данные комнат.
docker compose exec -T app vendor/bin/phpunit --testsuite Unit
# Базовый уровень на 2026-11-15 после расширения (анонимность, реакции, статистика): 49 тестов, 180 утверждений, OK (50 PHPUnit-deprecation), ~20 с.

docker compose exec -T app php artisan route:list --except-vendor
docker compose exec -T app php artisan event:list
docker compose exec -T app php artisan schedule:list          # rooms:lock-stale --days=7, 04:15
docker compose exec -T app php artisan optimize:clear         # сброс кешей конфига/маршрутов/вью
docker compose exec -T app php artisan orchid:admin           # создать администратора
docker compose exec -T app php artisan workman start          # шлюз вручную (в стеке уже поднят сервисом socket)
docker compose restart socket                                 # ОБЯЗАТЕЛЬНО после правок кода шлюза: routes/socket.php,
                                                              # слушатели, EventServiceProvider, модели — долгоживущий процесс
                                                              # держит старый код в памяти (запрос молча не отвечает)

npm run build                     # сборка фронтенда; меняет public/build — обновляй осознанно
docker compose config --quiet     # валидация dev-стека (добавь -f docker-compose.prod.yml для прода)
```

Локальный PHP на рабочей машине (8.4) ниже требуемого: `php vendor/bin/phpunit` вне контейнера падает на composer platform_check. Проверки запускай в контейнере — там PHP 8.5.

## Что не делать без отдельного согласования

- Не менять состав и имена socket-действий, структуру JSON-поля `vote`/`data`, схему БД и миграции.
- Не трогать `docker-compose*.yml`, `docker/*`, `.env.example` — это прод-путь развёртывания.
- Не переделывать модель прав и аутентификации: одно изменение затрагивает все действия сразу.
- Не запускать `php artisan migrate:fresh`, `phpunit` (полный набор) и другие операции, стирающие локальные данные комнат.
- Не переписывать `README.md` и существующие документы `docs/` «под шаблон»: они описывают фактические прод-реалии.

## Тренажёр понимания архитектуры

`.agents/skills/architecture-training/SKILL.md` — интерактивная проверка понимания проекта (задания по реальному коду, моделируемая диагностика, оценка). Запускается только вручную, по явной просьбе; к обычным задачам разработки не подключён и ничего не запускает сам.
