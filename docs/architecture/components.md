# Компоненты системы (C4, уровни 2–3)

> Состояние на 2026-11-15. Внутренняя структура и связи. Контекст — в `system-context.md`, детали подсистем — в `../modules/`.

## 1. Уровень контейнеров: процессы и хранилище

| Контейнер | Технология | Что делает | Точка входа |
|---|---|---|---|
| **web** | nginx 1.27 | Точка входа: статика, проксирование PHP-FPM, апгрейд WebSocket в шлюз | `docker/nginx.conf` |
| **app** | PHP 8.5 + PHP-FPM | SPA-шелл, `/locale`, админка Orchid, миграции при старте | `public/index.php`, `docker/entrypoint.sh` |
| **socket** | PHP 8.5 CLI + workerman | WebSocket-шлюз: приём сообщений, события, рассылка | `php artisan workman start` → `app/Console/Commands/WorkermanCommand.php` |
| **scheduler** | PHP 8.5 CLI | `schedule:work`: запирание «забытых» комнат (`rooms:lock-stale`) | `app/Console/Kernel.php` |
| **db** | MariaDB 11.4 | Хранение комнат, задач, подключений, данных админки | `database/migrations/` |
| **vite** (только dev-профиль) | Node 22 | Сборка/хот-релоад фронтенда | `vite.config.js` |

Внутри шлюза работают три роли GatewayWorker: `Register` (127.0.0.1:1236, служебный реестр), `Gateway` (WebSocket на `WEBSOCKET_BIND_PORT`, пинг каждые 30 с, `pingNotResponseLimit=1`) и `BusinessWorker` (**2 процесса**, обработка событий; `eventHandler` — `App\Events\Workerman`).

```mermaid
flowchart LR
  browser["Браузер (Vue 2 SPA)"]
  nginx["nginx (web)"]
  php["PHP-FPM (app)"]
  subgraph gw["Контейнер socket: workerman"]
    reg["Register :1236"]
    gate["Gateway :3000 (WS)"]
    bw["BusinessWorker x2"]
    gate <--> reg
    bw <--> reg
  end
  db[("MariaDB (db)")]
  sch["scheduler (schedule:work)"]

  browser -- "HTTP" --> nginx
  nginx -- "FastCGI" --> php
  nginx -- "WS upgrade" --> gate
  browser -. "WS JSON" .-> gate
  php --> db
  bw --> db
  sch --> db
```

## 2. Уровень компонентов: HTTP-часть (`app`)

| Компонент | Ответственность | Файлы |
|---|---|---|
| HTTP-middleware | Выдача `uid`-cookie, выбор языка, доверие прокси, CSRF/сессии для обычных запросов | `app/Http/Kernel.php`, `app/Http/Middleware/*` |
| SPA-шелл | Отдаёт `resources/views/app.blade.php` с метатегами, переводами (`__('ui')`), адресом сокета, ключом reCAPTCHA | `routes/web.php`, `resources/views/app.blade.php` |
| Переключение языка | `GET /locale/{locale}` пишет язык в сессию | `routes/web.php`, `app/Http/Middleware/SetLocale.php` |
| Админка Orchid | Экраны, фильтры, презентеры, права ролей | `routes/platform.php`, `app/Orchid/**`, `app/Providers/*` |
| Планировщик | Ежедневное запирание комнат без активности | `app/Console/Kernel.php`, `app/Console/Commands/LockStaleRooms.php` |

## 3. Уровень компонентов: шлюз (`socket`)

Поток одного входящего сообщения:

```mermaid
sequenceDiagram
  participant C as Клиент (Socket.ts)
  participant G as Gateway (WS)
  participant W as События Workerman
  participant L as Слушатели (app/Listeners)
  participant DB as MariaDB
  participant R as SocketRouter

  C->>G: JSON {type, action, request_id?, params?}
  G->>W: onMessage(client_id, data)
  W->>L: event("server.socket.message")
  L->>L: Message::handle — ping / request / событие
  alt type = request
    L->>R: routing(data, client_id)
    R->>L: вызов метода контроллера (routes/socket.php)
    L->>DB: чтение/запись
    L->>G: sendToAll(ответ, [client_id])
  else есть action
    L->>L: event("socket.<action>")
    L->>DB: чтение/запись слушателем Room\*
    L->>G: sendToAll(результат, участники комнаты)
  end
  G->>C: JSON результат
```

| Компонент | Ответственность | Файлы |
|---|---|---|
| Команда шлюза | Конфигурация Register/Gateway/BusinessWorker, TLS и порт | `app/Console/Commands/WorkermanCommand.php`, `config/websocket.php` |
| Хуки воркера | Превращают системные события GatewayWorker в события Laravel (`server.socket.*`) | `app/Events/Workerman.php` |
| Разбор сообщений | Классифицирует входящий JSON: ping / request / событие | `app/Listeners/Message.php` |
| Маршрутизатор запросов | Карта `action → контроллер@метод`, ответ отправителю по `request_id` | `app/Services/SocketRouter.php` (+ `SocketRouterContract`, `routes/socket.php`) |
| Слушатели комнаты | Одно действие — один класс, наследник `SocketListeners` | `app/Listeners/Room/*` |
| Транспорт и рассылка | Обёртки над `Gateway::sendToAll` / `sendToCurrentClient`, таймеры, uid-группы | `app/Traits/SocketSendlerMessageTrait.php`, `app/Listeners/Socket/SendToAll.php` |
| Состояние подключений | Реестр подключений, восстановление, онлайн | `app/Models/Connections.php`, `UserConnect.php`, `Close.php`, `OnlineUpdate.php` |

Ключевое следствие конструкции: **слушатели не хранят состояние в памяти.** Кто в какой комнате — определяется запросом к `connections`; рассылка в комнату собирается из тех же записей (`RoomsRepository::sendToRoom`). Именно поэтому шлюз можно перезапускать без потери комнат и почему работают два процесса BusinessWorker.

## 4. Компоненты домена (комнаты, задачи, голосование)

| Компонент | Ответственность | Файлы |
|---|---|---|
| Контроллеры-обработчики запросов | Тонкие адаптеры socket-запросов к репозиториям | `app/Http/Controllers/{Rooms,Tasks,News,Captcha}Controller.php` |
| Репозитории | Доступ к данным комнат/задач, часть правил (порядок задач, клонирование, рассылка изменений) | `app/Repositories/*` (интерфейсы + реализации, привязка в `AppServiceProvider`) |
| Модели | Схема данных, связи, признаки (`hasPassword`, `clientIsOwner`, `getRoomUsers`), генерация `hash` | `app/Models/{Rooms,Tasks,Connections,News}.php` |
| Стадии комнаты | `wait` (0) / `vote` (1) / `result` (2) | `app/Enums/StagesOfRoom.php` |

Направление зависимостей: контроллеры → репозитории (через интерфейсы) → модели → БД. Слушатели используют репозитории и модель `Connections` напрямую. Никакой слой не зависит от слушателей — обратная связь возможна только через событие (`$this->event->dispatch(...)`).

Подробности: `../modules/rooms-tasks.md`.

## 5. Компоненты фронтенда

| Компонент | Ответственность | Файлы |
|---|---|---|
| Точка входа | Создание Vue-приложения, роутер, `$t`/`$locale`/`$cardset`, чтение `uid` из cookie | `resources/js/app.js`, `resources/js/routes.js` |
| Корневой вид | Создаёт единственный экземпляр сокета, регистрирует `user.connect`, переключатели темы и языка | `resources/js/views/App.vue` |
| Socket-клиент | WebSocket с переподключением, очередь исходящих, ping, `request`/`response` по `request_id`, группы слушателей | `resources/js/modules/Socket.ts` |
| Страницы | Главная (свои комнаты, uid, история), комната (основной UI), новости, о проекте | `resources/js/pages/*.vue` |
| Компоненты комнаты | Карты и подтверждение оценки, список задач с перетаскиванием, список участников, чат, секундомер, график, формы | `resources/js/components/*.vue` |
| Наборы карт | Встроенные наборы (Default, Alternative, Fibonacci, Numerical, Yes/No) | `resources/js/modules/CardSets.ts` |

Подробности: `../modules/frontend-spa.md`.

## 6. Хранение и передача состояния

```mermaid
flowchart LR
  subgraph server["Сервер"]
    DB[("MySQL: rooms, tasks, connections")]
  end
  subgraph client["Браузер"]
    LS["localStorage: rooms, tasks-<hash>, messages-<hash>, visitHistory"]
    CK["cookie: uid, username"]
    MEM["Состояние Vue: users, stage, room, average"]
  end
  DB -- "ответ на room.get / room.parameters / task.get" --> LS
  LS -- "немедленный рендер до ответа сервера" --> MEM
  MEM -- "socket-сообщения" --> DB
  CK -- "uid в каждом запросе/сообщении" --> DB
  DB -- "широковещательные события" --> MEM
```

Источник истины — база. Браузер держит копию для быстрой отрисовки и переживания перезагрузки; копия обновляется событиями и запросами, а не самостоятельными правками.

## 7. Чего в системе нет

Проверено по коду: нет очередей и воркеров очередей (`QUEUE_CONNECTION=sync`), нет Redis/внешнего кеша (`CACHE_STORE=file`), нет Laravel Echo/Pusher/Redis-бродкаста (`routes/channels.php`, `config/broadcasting.php` не используются, а соответствующая заготовка в `resources/js/bootstrap.js` закомментирована), нет HTTP-API для игровой логики (`routes/api.php` пуст), нет автоматического CI.
