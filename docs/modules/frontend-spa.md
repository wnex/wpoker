# Подсистема: клиентское приложение (Vue 2 SPA)

> Состояние на 2026-11-15. Как устроен браузерный клиент: сокет-клиент, страницы, компоненты, локальное состояние.

## Назначение

Отрисовывать интерфейс, держать единственное WebSocket-соединение и превращать сообщения сервера в состояние. HTTP используется только для загрузки страницы.

## Расположение реализации

| Что | Файлы |
|---|---|
| HTML-каркас | `resources/views/app.blade.php` (метатеги, `window.translations`, `window.locale`, `window.recaptchaSiteKey`, `data-socket`, инлайновые SVG-иконки темы) |
| Точка входа | `resources/js/app.js` (`$t`, `$locale`, `$cardset`, чтение `uid` из cookie, монтирование) |
| Маршруты | `resources/js/routes.js`: `/` (Home), `/room/:hash` (Room), `/news`, `/about` — режим `history` |
| Корневой вид | `resources/js/views/App.vue`: навигация, тема, язык, **создание сокета**, `user.connect`, счётчик онлайна |
| Сокет-клиент | `resources/js/modules/Socket.ts` |
| Страницы | `resources/js/pages/{Home,Room,News,About}.vue` |
| Компоненты | `resources/js/components/*.vue` |
| Наборы карт и реакции | `resources/js/modules/CardSets.ts`, `resources/js/modules/Reactions.ts` |
| Стили | `resources/sass/app.scss` (+ `_variables.scss`), Bootstrap 5.3 через SCSS |
| Сборка | `vite.config.js`, `package.json` (`npm run dev` / `npm run build`), результат в `public/build` |

## Сокет-клиент (`Socket.ts`)

| Возможность | Как реализована |
|---|---|
| Подключение | `new Socket(document.body.dataset.socket)` в `App.vue`; адрес вида `ws://host:3000` или `wss://host:443` приходит из HTML |
| Переподключение | раз в 1 секунду после `close` (повторно, бесконечно) |
| Очередь | пока соединение закрыто, исходящие сообщения и запросы копятся в массиве и отправляются при `open` |
| Пинг | своё сообщение `{type:'ping'}` каждые 30 секунд; таймер переставляется при любой отправке |
| Запрос/ответ | `socket.request(action, params)` возвращает промис; `request_id` (uuid v5) связывает ответ с промисом, обработчик удаляется после вызова |
| Подписки | `socket.on(action, callback, group)`, группа по умолчанию — текущая (`socket.group('room')`), снимается `off(action, cb)` / `offGroup(name)` |
| Жизненный цикл | `onOpen`/`onClose` с немедленным вызовом, если состояние уже такое |

Важная деталь: группы слушателей (`room`, `task`, `chat`, `card`, `nogroup`) — только клиентский механизм отписки компонентов при уходе со страницы. К группам GatewayWorker на сервере они отношения не имеют.

## Карта: подписки клиента ↔ действия сервера

| Компонент | Группа | Слушает | Отправляет |
|---|---|---|---|
| `views/App.vue` | `nogroup` | — | `user.connect` |
| `pages/Home.vue` | — | — | `room.get`, `room.create`, `room.update`, `room.delete`, `room.rebind`, `captcha.verify` (запросы) |
| `pages/Room.vue` | `room` | `room.entered.user`, `room.left.user`, `room.parameters`, `room.update`, `room.user.changeName`, `room.user.changeHasVote`, `room.vote.*`, `room.kicked.you`, `room.wait.password`, `room.user.disconnected`, `room.task.approve`, `room.task.remove` | `room.enter`, `room.leave`, `room.vote.start`, `room.vote.reset`, `room.vote.revote`, `room.task.approve`, `stats.get` (запрос) |
| `components/TaskList.vue` | `task` | `room.task.add`, `room.task.remove`, `room.task.update`, `room.task.update.all`, `room.task.approve`, `room.task.reactions`, `room.task.reactions.you` | `task.get`, `task.create`, `task.delete`, `task.update`, `room.task.update.all`, `room.reaction.toggle` |
| `components/TaskReactions.vue` | — (дочерний) | — | — (только событие `toggle` наверх) |
| `components/RoomStats.vue` | — (дочерний) | — | — (рисует данные из `stats.get`, полученные `Room.vue`) |
| `components/RoomSettings.vue` | — (дочерний) | — | `room.update` (запрос, только владелец) |
| `components/Chat.vue` | `chat` | `room.chat.message` | `room.chat.send` |
| `components/Cards.vue` | `card` | `room.card.shake` | `room.vote`, `room.task.approve`, `room.card.shake`, `room.update` (набор карт/свои карточки) |
| `components/Statistics.vue` | `nogroup` | `users.online.update` | — |
| `components/User.vue` | `nogroup` | — | `room.user.kick`, `room.user.toggle.hasVote`, `room.user.changeName` |

Полный контракт сообщений и их полей — в `realtime-gateway.md`.

## Состояние на клиенте

| Место | Что хранится | Время жизни |
|---|---|---|
| cookie `uid` | секретный идентификатор пользователя (читается из JS — cookie не `HttpOnly`), срок ~317 лет | до смены вручную |
| cookie `username` | имя для регистрации и входа. `Username.js` нормализует его до 150 символов и переносит `localStorage.name`, только если в cookie нет имени | до истечения cookie или смены в «Главной»/комнате |
| `localStorage.rooms` | последний полученный список своих комнат | до обновления с сервера |
| `localStorage['tasks-<hash>']` | копия задач комнаты | перезаписывается при получении списка и при каждом изменении |
| `localStorage['reactions-<hash>']` | свои реакции по задачам (для подсветки до ответа сервера) | перезаписывается при изменении |
| `localStorage['messages-<hash>']` | история чата (до 30 сообщений, включая серверные уведомления) | перезаписывается |
| `localStorage.visitHistory` | до 5 последних посещённых комнат | перезаписывается |
| состояние Vue | участники, стадия, активная задача, среднее, права (`isOwner`, `hasVote`), агрегат раскрытого раунда (`summary`), настройки комнаты, статистика | время жизни страницы |

Источник истины — сервер. Комната при входе получает полное состояние одним сообщением `room.parameters`, задачи — запросом `task.get`; дальше состояние поддерживается событиями. На каждом `open` приложение сначала отправляет `user.connect`, затем открытая страница — актуальный `room.enter`. Секундомер отображает `clock` от сервера и держит один локальный цикл обновления; `room.updated_at` на него не влияет.

## Ключевые страницы

**Home (`/`)** — свои комнаты (создание с проверкой reCAPTCHA, клонирование, удаление, установка пароля), ввод имени, показ/копирование секретного `uid`, смена `uid` (с подтверждением и запросом `room.rebind`), история посещений.

**Room (`/room/:hash`)** — основной интерфейс: шапка (название комнаты, значки статистики, QR-приглашения, настроек и секундомер; название переносится по словам, значки идут одной группой), ряд карт, кнопки владельца (начать/сбросить/пропустить/переголосовать), текущая задача (Markdown), список задач с перетаскиванием и реакциями, список участников со средним и графиком, чат. Имя и пароль комнаты правятся в окне настроек владельца (там же анонимность и командные события); при отсутствии неоценённых задач показывается сводка «все задачи оценены» со ссылкой на статистику. Звуки — `public/sounds/*` (`all-eyes-on-me.mp3` на старт голосования, `rhodesmas.mp3` на финал, `intuition.mp3` на сообщение чата).

**News (`/news`)** — список новостей, **About (`/about`)** — статическая страница.

## Потенциальные последствия изменений

- **Переименование или добавление `action`** требует правки сразу трёх мест: слушателя/карты на сервере, компонента-подписчика здесь и (при запросе) `SocketRouter`.
- **Изменение состава `room.parameters`** ломает восстановление состояния при входе — это единственное сообщение, которым комната получает всю картину.
- **Клиентские кеши в `localStorage`** переживают перезагрузку: при отладке «странного» состояния сначала очищай `localStorage`, иначе увидишь устаревшие задачи или сообщения.
- **Markdown рендерится с `:html="false"`** (`vue-markdown`) — HTML в задачах и чате не исполняется; включение `:html="true"` откроет XSS.
- **`vuedraggable` настроен на fallback-режим** (`forceFallback: true`) ради автопрокрутки — замена библиотеки перетаскивания затронет и порядок задач на сервере (`room.task.update.all`).

## Проверка

```bash
npm run dev     # dev-сервер Vite с хот-релоадом (или профиль docker: docker compose --profile dev up vite)
npm run build   # прод-сборка в public/build (обнови файлы сборки вместе с исходниками)
```

Ручная проверка сценария — два браузера (или обычное окно + приватное) в одной комнате: вход, голосование, подтверждение оценки владельцем, переподключение.

## Связанные документы

- Контракт сообщений: `realtime-gateway.md`
- Сценарии: `../workflows/room-lifecycle.md`, `../workflows/voting.md`
- Переводы в интерфейсе: `i18n.md`
- Решение по стеку: `../decisions/ADR-0003-vue2-vite-bootstrap5.md`
