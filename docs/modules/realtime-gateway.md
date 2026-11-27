# Подсистема: шина реального времени (WebSocket-шлюз)

> Состояние на 2026-11-15. Ключевой документ для любых правок взаимодействия клиента и сервера: здесь описан фактический контракт сообщений.

## Назначение

Принимать WebSocket-соединения браузеров, превращать входящие JSON-сообщения в действия сервера и рассылать результат участникам комнаты. Это единственный путь для игровой логики: HTTP-API для неё нет.

## Расположение реализации

| Роль | Файлы |
|---|---|
| Запуск и конфигурация воркеров | `app/Console/Commands/WorkermanCommand.php`, `config/websocket.php` |
| Хуки системных событий GatewayWorker | `app/Events/Workerman.php` |
| Разбор входящих сообщений | `app/Listeners/Message.php` |
| Маршрутизация запросов | `app/Services/SocketRouter.php`, `SocketRouterContract.php`, `routes/socket.php` |
| Действия | `app/Listeners/Room/*`, `app/Listeners/{UserConnect,Close,OnlineUpdate,Start,Stop,WebSocketConnect}.php` |
| Транспорт и рассылка | `app/Traits/SocketSendlerMessageTrait.php`, `app/Listeners/Socket/SendToAll.php` |
| Состояние подключений | `app/Models/Connections.php` |
| Регистрация событий | `app/Providers/EventServiceProvider.php` |

## Состав процессов

```
Register  text://0.0.0.0:1236        — служебный реестр GatewayWorker
Gateway   websocket://0.0.0.0:<WEBSOCKET_BIND_PORT>  (count=1, ping 30 c, pingNotResponseLimit=1)
BusinessWorker  count=2, registerAddress=127.0.0.1:1236, eventHandler=App\Events\Workerman
```

- Транспорт и TLS выбираются в `config/websocket.php`: `tcp` для `APP_ENV=local` или `WEBSOCKET_TLS=false`, иначе `ssl` с сертификатами `ssl/cert.pem` и `ssl/privkey.pem` (пути относительно рабочего каталога процесса).
- Клиент подключается по адресу из HTML: `data-socket="{{config('websocket.host').':'.config('websocket.port')}}"`, то есть `APP_SOCKET` + `APP_SOCKET_PORT` (в `.env` хост указывается **без порта**).
- `pingInterval=30` и `pingData=''` — шлюз сам разрывает молчащее соединение; клиент дополнительно посылает своё сообщение `{type:"ping"}` каждые 30 секунд.

**Важно (подтверждено кодом):** группы GatewayWorker используются только частично. При входе в комнату клиент добавляется в группу `room:<hash>` (`Enter.php`), при выходе — удаляется (`Leave.php`), но **рассылка группой не пользуется**: `RoomsRepository::sendToRoom` выбирает `client_id` из таблицы `connections`, а метод `Gateway::getClientIdByGroup` в проекте не вызывается. Следствие для правок: логика «кто в комнате» всегда должна идти через `connections`.

## Разбор входящего сообщения

`App\Events\Workerman::onMessage($client_id, $data)` публикует событие `server.socket.message`; его слушатель `App\Listeners\Message`:

1. `json_decode($data, true)` — без проверки результата;
2. `type === "ping"` → выход (ответ даёт сам шлюз);
3. `type === "request"` → `SocketRouter::routing($data, $client_id)`;
4. иначе, если есть ключ `action` → `event("socket.{$action}", [$data, $client_id])`.

Из этого следуют два практических правила: `type:"request"` без `params` ломает обработчик (ключ не проверяется), а любое сообщение с `action` без `type` трактуется как событие.

## Контракт: запросы клиента (нужен ответ)

Регистрация в `routes/socket.php`. Ответ уходит **только отправителю** в виде `{type:"request", action, request_id, data}`.

| action | Метод | Параметры (`params`) | Ответ |
|---|---|---|---|
| `room.get` | `RoomsController@get` | `owner` | массив комнат владельца; без `owner` — пустой массив |
| `room.create` | `RoomsController@create` | `name`, `owner`, `clone?` (id клонируемой комнаты) | созданная модель `Rooms` |
| `room.update` | `RoomsController@update` | `id`, `owner`, `name?`, `password?`, `cardset?`, `owner_client_id?` | обновлённая модель либо `null`, если владелец не совпал |
| `room.delete` | `RoomsController@delete` | `id`, `owner` | число удалённых записей |
| `room.rebind` | `RoomsController@rebind` | `owner` (текущий uid), `new_uid` | `true`/`false`; переносит все комнаты на новый uid |
| `task.get` | `TasksController@get` | `room` (hash) | массив задач комнаты; каждая задача содержит `reaction_counts` и `my_reactions` (свои реакции запросившего) |
| `task.create` | `TasksController@create` | `text`, `user` (uid владельца), `room` (hash) | задача или `null` |
| `task.update` | `TasksController@update` | `id`, `user`, `text?`, `story_point?`, `story_point_view?` | задача или `null` |
| `task.delete` | `TasksController@delete` | `id`, `user` | `true`/`false` |
| `stats.get` | `StatsController@get` | `room` (hash) | `{totals, tasks[], records[], insights[]}` — статистика комнаты, доступна любому участнику |
| `new.get` | `NewsController@get` | — | массив новостей (по убыванию даты) |
| `captcha.verify` | `CaptchaController@verify` | `action`, `token` | `{success: bool}` |

## Контракт: события клиента (результат — в комнату)

Регистрация в `app/Providers/EventServiceProvider.php` как `socket.<action>`.

| action | Слушатель | Параметры | Кому уходит результат |
|---|---|---|---|
| `user.connect` | `UserConnect` | `name`, `uid` | никому напрямую; один раз создаёт запись в `connections`, привязывает uid, обновляет онлайн |
| `room.enter` | `Room\Enter` | `room` (hash), `name`, `uid`, `password` | вошедшему — `room.parameters` (+ `room.vote.you`), комнате — `room.entered.user`, `room.left.user`; при неверном пароле — `room.wait.password` |
| `room.leave` | `Room\Leave` | `room` (hash) | комнате — `room.left.user` |
| `room.user.changeName` | `Room\UserChangeName` | `room`, `name` | если пользователь в комнате — ей уходит `room.user.changeName`; из «Главной» сохраняется только имя подключения |
| `room.user.kick` | `Room\UserKick` | `room`, `id` (client_id) | комнате — `room.left.user`, выкинутому — `room.kicked.you` |
| `room.vote.start` | `Room\VoteStart` | `room` | комнате — `room.vote.start` (только если действие от владельца) |
| `room.vote` | `Room\Vote` | `room`, `point`, `view` | комнате — `room.vote`; голосующему — `room.vote.you`; затем проверка `server.room.vote.finish` |
| `room.vote.reset` | `Room\VoteReset` | `room` | комнате — `room.vote.reset` (только владелец) |
| `room.vote.revote` | `Room\Revote` | `room` | комнате — `room.vote.revote` (владелец, только после раскрытия) |
| `room.task.approve` | `Room\TaskApprove` | `id`, `point`, `view` | комнате — `room.task.approve` + уведомление в чате, затем сброс и старт голосования по следующей задаче |
| `room.task.update.all` | `Room\TaskUpdateAll` | `room`, `tasks[]` (`id`, `order`) | комнате — `room.task.update.all`; при необходимости перезапускает голосование |
| `room.chat.send` | `Room\ChatSend` | `room`, `message`, `name?` | комнате — `room.chat.message` |
| `room.reaction.toggle` | `Room\ReactionToggle` | `room`, `id` (задача), `view` (код реакции) | комнате — `room.task.reactions` (счётчики); автору — `room.task.reactions.you` (свои коды) |
| `room.card.shake` | `Room\CardShake` | `room`, `view` | комнате — `room.card.shake` (декоративная реакция карты) |

## Контракт: события сервера → клиент

Все рассылки идут через событие `server.socket.sendToAll` → `App\Listeners\Socket\SendToAll` → `Gateway::sendToAll($json, $client_id_array, $exclude)`.

| action | Когда | Данные |
|---|---|---|
| `users.online.update` | после подключения и отключения | `quantity` — число активных уникальных uid |
| `room.parameters` | после успешного входа | `client_id`, `id`, `name`, `users[]`, `isOwner`, `stage`, `hasPassword`, `hasVote`, `task`, `cardset`, `time` (для старых клиентов, начало раунда либо `null`), `clock`, `revealed`, `summary`, `anonymous`, `settings` |
| `room.entered.user` | о новом участнике | `id`, `name`, `isOwner`, `hasVote` |
| `room.left.user` | выход, кик, отключение, восстановление сессии | `id` |
| `room.user.disconnected` | обрыв связи (до таймера удаления) | `id` |
| `room.kicked.you` | участника вытеснили | — |
| `room.wait.password` | нужен пароль / пароль неверен | `name`, `wrong` |
| `room.update` | изменились параметры комнаты | `name`, `cardset`, `hasPassword`, `settings`, `owner_client_id` |
| `room.vote.start` | начато голосование | `stage`, `task`, `anonymous`, `clock` |
| `room.vote` | кто-то поставил оценку | `id` |
| `room.vote.you` | ваша оценка | `id`, `vote`, `voteView` |
| `room.vote.final` | проголосовали все, либо восстановлен уже раскрытый обычный голос | `users[]` с оценками и `summary` (`counts`, `voters`, `average`, `distinct`), `anonymous`, `clock`. **В анонимном режиме `users[]` приходит без `vote`/`voteView`** |
| `room.vote.reset` / `room.vote.revote` | сброс / переголосование | сброс без дополнительных полей; `revote`: `stage`, `task`, `anonymous`, `clock` |
| `room.task.add` / `room.task.update` / `room.task.remove` / `room.task.update.all` / `room.task.approve` | изменения задач | соответствующий объект задачи, `id`, `tasks[]`, `point` + `view` |
| `room.task.reactions` | кто-то переключил реакцию | `id` (задача), `reactions` (счётчики `код → n`, авторы не раскрываются) |
| `room.task.reactions.you` | ваши реакции на задачу (только вам) | `id`, `reactions` (массив кодов) |
| `room.chat.message` | сообщение чата и серверные уведомления | `id`, `author_id`, `author_name`, `message`, `date`, `notification`, `event_key` + `event_params` (для командных событий) |
| `room.card.shake` | реакция карты | `view` |
| `room.user.changeName` / `room.user.changeHasVote` | смена имени / права голоса | `id`, `name`, `hasVote` |

`clock` — `null` в ожидании либо `{seconds, running, partial}`: сумма измеренных интервалов задачи на момент отправки (может быть `null`), можно ли продолжать отсчёт по текущей стадии, неполна ли история. Результат и переходы сохраняются под блокировкой строки комнаты; рассылки выполняются после сохранения. `stats.get` дополнительно отдаёт `tasks[].timing_partial`, `tasks[].revealed_rounds`, `totals.incomplete_timing` и `totals.revote_sample`. Поля `idle` оставлены для совместимости и не зависят от длительности.

Серверные сообщения без клиента-инициатора: `server.socket.start|stop|webSocketConnect|close`, `server.online.update`, `server.room.vote.finish`.

## Восстановление подключения и отключение

`App\Listeners\Close` (событие `server.socket.close`):

1. если у соединения была комната, ставится неповторяющийся таймер (`Workerman\Timer::add`): 60 секунд, либо **600**, если участник уже голосовал;
2. запись помечается `active = false`, участникам уходит `room.user.disconnected`;
3. по истечении таймера `deleteConnection` удаляет запись, рассылает `room.left.user` и по каждой комнате публикует `server.room.vote.finish`.

Если участник вернулся раньше, `Room\Enter` находит неактивную запись с тем же `uid` в этой комнате, переносит голос на новое подключение и удаляет старое. Предыдущее имя используется, если актуальное имя не пришло. Под той же блокировкой комнаты вытесняются другие подключения того же `uid`.

**Важно:** таймер создаётся в конкретном процессе BusinessWorker. Перезапуск шлюза обрывает таймеры, записи останутся с `active = false` до следующего события (`server.socket.stop` при остановке очищает таблицу `connections` целиком).

## Инварианты, которые нельзя нарушать

1. `action` — часть контракта. Переименование требует синхронной правки `routes/socket.php` или `EventServiceProvider`, слушателя и клиента (`resources/js/pages/*`, `resources/js/components/*`).
2. Новый слушатель комнаты наследуется от `App\Listeners\SocketListeners` и получает зависимости через конструктор; сам класс ничего не делает, кроме разбора и рассылки.
3. Рассылка только через `sendToRoom` / `sendToAll`; прямой вызов `Gateway::` вне трейта не используется.
4. Событие `server.socket.sendToAll` ожидает три аргумента: `[$data, $client_id_array, $exclude_client_id]`.
5. `Connections.id` — это client_id шлюза: он меняется при переподключении, `uid` — нет. Вся идентификация долговременных сущностей — по `uid`.
6. **Шлюз — долгоживущий процесс.** Правки кода, который он держит в памяти (`routes/socket.php`, слушатели, `EventServiceProvider`, модели), вступают в силу только после перезапуска: `docker compose restart socket` (в проде — `php artisan workman reload/restart`). Без перезапуска новое действие молча не отвечает на запросы, а новый слушатель не вызывается. `app` (php-fpm) перечитывает код на каждый запрос и перезапуска не требует.
7. Оценки участников уходят в комнату только из `VoteFinish`, и только если раунд не анонимный (`Rooms::roundIsAnonymous()`).

## Инварианты, которые сейчас не соблюдаются

- Параметры сообщений не валидируются: отсутствие `params`, `params` без нужных ключей, `id`/`value` в `room.user.toggle.hasVote` приводит к предупреждениям PHP, а не к понятной ошибке. Исключение — новые `stats.get` и `room.reaction.toggle`: они проверяют наличие полей и молча выходят.
- Группа `room:<hash>` поддерживается, но не используется при рассылке (см. выше).

Подробности проблем и рисков — в `../TECHNICAL_DEBT.md`; сценарии — в `../workflows/`.

## Тесты

- `tests/Unit/Listeners/MessageTest.php` — классификация сообщений (ping/request/event).
- `tests/Unit/Services/SocketRouterTest.php` — карта маршрутов и отправка ответа с `request_id`.

Проверка на живом стеке:

```bash
docker compose exec -T app php artisan event:list
docker compose exec -T app vendor/bin/phpunit --testsuite Unit
```
