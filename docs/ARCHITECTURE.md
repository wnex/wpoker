# ARCHITECTURE.md — архитектура приложения

> Состояние на 2026-11-15 (коммит `e2358cf`), проверено по коду и работающему стеку. Факты, выведенные логически, помечены как предположения.

Высокоуровневое описание: как система устроена, из каких подсистем состоит, как ходят данные. Детали — в `architecture/`, `modules/`, `workflows/`, обоснования решений — в `decisions/`.

## 1. Архитектурный стиль

**Монолит Laravel, запущенный в двух долгоживущих процессах, с SPA-клиентом и общим состоянием в MySQL.**

- **Процесс 1 — HTTP (PHP-FPM за nginx).** Отдаёт SPA-шелл, файлы из `public/`, админку Orchid `/admin`, переключение языка `/locale/{locale}`. Игровой логики по HTTP нет.
- **Процесс 2 — WebSocket-шлюз** (`php artisan workman start`, workerman + GatewayWorker). Поднимает тот же Laravel-bootstrap и обрабатывает все игровые сообщения.
- **Клиент — Vue 2 SPA** (сборка Vite в `public/build`), общается с сервером только через WebSocket; HTTP используется один раз — для загрузки страницы.
- **Общее состояние — таблицы MySQL** (`rooms`, `tasks`, `connections`), а не память воркеров. Поэтому шлюз можно рестартовать, а клиент — переподключить без потери комнат и голосов.
- **Внутренняя шина — события Laravel.** Шлюз превращает входящий JSON в событие (`socket.*`, `server.*`), а слушатели рассылают результат через GatewayWorker.

```mermaid
flowchart LR
  B["Браузер: Vue 2 SPA"]
  N["nginx (web)"]
  A["PHP-FPM: приложение<br/>(shell, /admin, /locale)"]
  S["Шлюз workerman<br/>Gateway :3000 + BusinessWorker x2"]
  D[("MariaDB 11.4")]
  B -- "GET / , /room/{hash}" --> N --> A
  B <-. "WebSocket JSON" .-> S
  A --> D
  S --> D
```

## 2. Подсистемы и их ответственность

| Подсистема | Ответственность | Где |
|---|---|---|
| SPA-шелл и HTTP-часть | Отдать HTML-каркас с метатегами, переводами и адресом сокета; админка; переключение языка | `routes/web.php`, `resources/views/app.blade.php`, `routes/platform.php` |
| Шина сообщений (шлюз) | Приём WebSocket, разбор сообщений, маршрутизация запросов, публикация событий, рассылка, ping, кик при переподключении | `app/Console/Commands/WorkermanCommand.php`, `app/Events/Workerman.php`, `app/Listeners/Message.php`, `app/Services/SocketRouter.php`, `app/Listeners/*` |
| Комнаты и задачи | CRUD комнат и задач, права владельца, активная задача, порядок задач, автоматическое запирание «забытых» комнат | `app/Http/Controllers/RoomsController.php`, `TasksController.php`, `app/Repositories/*`, `app/Models/*`, `app/Console/Commands/LockStaleRooms.php` |
| Голосование | Стадии комнаты, голоса участников, финализация, подтверждение оценки, переголосование, право голоса | `app/Listeners/Room/Vote*.php`, `TaskApprove.php`, `TaskUpdateAll.php`, `app/Enums/StagesOfRoom.php` |
| Присутствие и подключения | Реестр подключений (клиент ↔ uid ↔ комната), восстановление после обрыва, онлайн-счётчик, кик | `app/Models/Connections.php`, `app/Listeners/UserConnect.php`, `Close.php`, `OnlineUpdate.php`, `Enter.php` |
| Идентификация | Выдача и хранение `uid`, привязка к подключению и к владению комнатой | `app/Http/Middleware/UuidCookieCreate.php`, `resources/js/app.js` |
| Интерфейс (SPA) | Страницы, компоненты, socket-клиент с переподключением, локальные кеши, тема, звук | `resources/js/**` |
| Локализация | Словари en/ru, выбор языка, подстановка переводов в Vue | `app/Http/Middleware/SetLocale.php`, `resources/lang/*/ui.php`, `resources/js/app.js` |
| Админка | Просмотр и правка данных, публикация новостей, роли пользователей | `app/Orchid/**`, `routes/platform.php` |
| Развёртывание | Образы, nginx, ожидание БД, миграции, кеши, шлюз и шедулер как сервисы | `docker/`, `docker-compose*.yml` |

Подробности: `modules/realtime-gateway.md`, `modules/rooms-tasks.md`, `modules/frontend-spa.md`, `modules/i18n.md`, `modules/admin-orchid.md`.

## 3. Как ходят данные

### 3.1 Запрос клиента (нужен ответ)
Клиент отправляет JSON с `type: "request"`, `action`, `request_id`, `params`. Шлюз через событие `server.socket.message` попадает в `App\Listeners\Message`, тот передаёт сообщение в `App\Services\SocketRouter`, который вызывает метод контроллера из карты маршрутов (`routes/socket.php`) и отправляет ответ **только этому клиенту**: `{type: request, action, request_id, data}`. Клиент сопоставляет `request_id` и разрешает промис.

Так работают: `room.get/create/update/delete/rebind`, `task.get/create/update/delete`, `new.get`, `captcha.verify`.

### 3.2 Событие клиента (результат нужен комнате)
Клиент отправляет JSON с `action` (без `type: request`). `Message` публикует событие `socket.<action>`; слушатель из `app/Listeners/Room/*` выполняет действие, меняет БД и рассылает результат участникам комнаты через событие `server.socket.sendToAll` → `App\Listeners\Socket\SendToAll` → `Gateway::sendToAll`.

Так работают: вход/выход из комнаты, голосование, чат, задачи, кик, смена имени, «пасхалки» карт.

### 3.3 Серверные события
Внутренние события без клиента-инициатора: `server.online.update` (онлайн-счётчик), `server.room.vote.finish` (проверка «все проголосовали»), `server.socket.start/stop/webSocketConnect/close`.

Полный контракт сообщений с полями — `modules/realtime-gateway.md`.

## 4. Хранение данных

| Таблица | Что хранит | Ключевые особенности |
|---|---|---|
| `rooms` | Комнаты: `name`, `hash` (UUID, уникальный, ключ маршрута), `stage`, `owner` (uid владельца), `password`, `cardset` (JSON), `active_task_id` | `hash` генерируется в `Rooms::boot()`; `active_task_id` — внешний ключ на активную задачу с `ON DELETE SET NULL` |
| `tasks` | Задачи комнаты: `text`, `order`, `room_id`, `story_point`, `story_point_view` | Внешний ключ на `rooms` с `ON DELETE CASCADE`; оценки — строки |
| `connections` | Реестр подключений: `id` (= client_id шлюза, строка 20), `uid`, `room_id` (hash комнаты), `name`, `active`, `vote` (JSON), `data` (JSON) | Собственного автоинкремента нет, ключ — client_id; внешних ключей нет |
| Таблицы Orchid | Пользователи админки, роли, привязки, вложения, уведомления | Стандартные для `orchid/platform` |

Схема JSON-поля `vote`: `{is_voted: bool, has_vote: bool, value: <оценка>|null, view: <подпись>|null}` — по одной такой записи на подключение.

Кеши приложения: `CACHE_STORE=file`, `SESSION_DRIVER=file`, `QUEUE_CONNECTION=sync` — очередей и внешнего кеша в проекте нет.

## 5. Внешние зависимости

- **MariaDB/MySQL** — единственное хранилище состояния (в том числе присутствия и голосов).
- **Google reCAPTCHA v3** — проверка при создании комнаты (ключ сайта в HTML, секрет в `.env`; серверная проверка идёт отдельным socket-запросом `captcha.verify`).
- **Яндекс.Метрика** — счётчик в шаблоне.
- **Внешние CDN** — шрифт Roboto (в `resources/sass/app.scss`) и Font Awesome 4.7 (в `app.blade.php`).
- **Reverse proxy** с TLS (в проде) — либо TLS поднимает сам шлюз (`WEBSOCKET_TLS=true`), либо ws терминируется на прокси.
- **Docker/Compose** или systemd (LXC/VPS) — способ запуска двух процессов и шедулера.

Детали и диаграмма окружения — `architecture/system-context.md`.

## 6. Технические ограничения, влияющие на архитектуру

1. **Игровая логика недоступна без WebSocket.** Если шлюз лежит, интерфейс загрузится, но комнаты работать не будут; HTTP-API для игровой части нет.
2. **Идентификация приходит от клиента.** WebSocket-соединение не проходит через Laravel-сессию и cookie, поэтому `uid` и имя передаются в самих сообщениях и не сверяются с cookie. Права проверяются в момент действия (`Rooms::clientIsOwner`).
3. **Состояние в БД, воркеров два.** Каждое событие читает/пишет MySQL; согласованность обеспечивается запросами к БД, а не памятью процесса. Таймеры (`Close`) живут в конкретном воркере.
4. **Linux-предпосылка в коде.** `hash` комнаты и `uid` посетителя генерируются чтением `/proc/sys/kernel/random/uuid`; вне Linux они пустые.
5. **Клиент кеширует состояние в localStorage** (комнаты, задачи, сообщения, история посещений) и получает актуальное при входе в комнату. Рассинхронизация возможна, если событие потеряно при обрыве — интерфейс лечится перезагрузкой.
6. **Одна активная задача на комнату**; параллельных голосований архитектура не поддерживает.

## 7. Принципы, которым следует проект (наблюдаемые)

Это не декларация автора, а то, что видно по коду; полезно как ориентир при изменениях.

- Тонкий HTTP-слой, толстый реал-тайм: любое новое игровое действие — socket-сообщение.
- Единый формат сообщений: `action`-строка связывает клиент, карту `routes/socket.php` и `EventServiceProvider`; никаких схем и валидаторов на этом уровне нет.
- Рассылка всегда идёт через два вызова: `$this->rooms->sendToRoom(...)` (участникам комнаты) и `$this->sendToAll(...)` (по списку клиентов).
- Слушатели — один класс на одно действие, наследник `App\Listeners\SocketListeners`.
- Ошибки «мягкие»: ненайденная комната/задача → `return` без исключения.
- Состояние интерфейса — на клиенте, состояние игры — в БД.

## 8. Ссылки

- Контекст системы: `architecture/system-context.md`
- Контейнеры и компоненты: `architecture/components.md`
- Контракт сообщений и шлюз: `modules/realtime-gateway.md`
- Решения и их последствия: `decisions/`
- Известные проблемы: `TECHNICAL_DEBT.md`
