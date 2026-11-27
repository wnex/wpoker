# Сценарий: жизненный цикл комнаты и подключения

> Состояние на 2026-11-15. Точки входа, ветвления, обработка ошибок. Голосование — в `voting.md`.

## Участники сценария

- **Клиент** — Vue-приложение (`pages/Home.vue`, `pages/Room.vue`, `modules/Socket.ts`).
- **Шлюз** — `Events\Workerman` → `Listeners\Message` → слушатели.
- **Маршрутизатор запросов** — `SocketRouter` + `routes/socket.php` (для `room.*` запросов).
- **БД** — таблицы `rooms`, `connections`, `tasks`.

## 1. Создание комнаты

```mermaid
sequenceDiagram
  participant U as Пользователь
  participant H as Home.vue
  participant R as reCAPTCHA (Google)
  participant W as Шлюз
  participant C as RoomsController
  participant DB as БД

  U->>H: вводит название, жмёт «Создать комнату»
  H->>H: проверка непустого названия
  H->>R: recaptcha-v3 execute('room/create')
  R-->>H: токен
  H->>W: request captcha.verify {action, token}
  W->>R: серверная проверка токена
  W-->>H: {success: true/false}
  alt success
    H->>W: request room.create {name, owner: uid}
    W->>C: create(params)
    C->>DB: insert rooms (hash генерируется в модели)
    W-->>H: созданная комната
    H->>H: unshift в список, сохранить в localStorage
  else проверка не прошла
    H->>U: тихо возвращает false (сообщения об ошибке нет)
  end
```

Особенности: `clone` (клонирование) добавляет в запрос `clone: <id>` — репозиторий копирует `cardset` и `password`. Проверка reCAPTCHA выполняется **на клиенте** (запрос `captcha.verify`), само создание комнаты на сервере капчу не проверяет — см. `../TECHNICAL_DEBT.md`.

## 2. Вход в комнату

Точка входа: `Room.vue` при подключении сокета (`socket.onOpen → enterRoom`) или при переходе между комнатами (`beforeRouteUpdate`). На первом соединении и при переподключении `App.vue` отправляет `user.connect` раньше входа; оба сообщения читают актуальную cookie `username`. При переходе между комнатами сначала отправляется `room.leave` для старой комнаты, затем `room.enter {room, name, uid, password}` для новой.

```mermaid
sequenceDiagram
  participant C as Room.vue
  participant W as Шлюз
  participant E as Room\Enter
  participant DB as БД
  participant Others as Участники комнаты

  C->>W: room.enter (password: "")
  W->>E: handle(data, client_id)
  E->>DB: rooms where hash = room
  alt комнаты нет
    E-->>W: return (клиент ничего не получает)
  else есть пароль и пользователь не владелец
    E-->>C: room.wait.password {name, wrong}
    C->>C: prompt() — спросить пароль (не более 3 попыток)
    C->>W: room.enter (с паролем)
  else доступ разрешён
    E->>DB: искать неактивное подключение того же uid в комнате
    opt найдено (переподключение)
      E->>DB: перенести vote; при отсутствии актуального имени взять прежнее; удалить старое
      E->>Others: room.left.user (старый client_id)
    end
    E->>DB: убрать из комнаты другие подключения этого uid
    E->>Others: room.left.user (для каждого) + room.kicked.you (им самим)
    E->>DB: сохранить connections.room_id и нормализованное имя
    E->>Others: room.entered.user {id, name, isOwner, hasVote}
    E-->>C: room.parameters {id, name, users, isOwner, stage, hasPassword, task, cardset, clock, time, revealed, summary, anonymous, settings}
    opt голос уже был (переподключение проголосовавшего)
      E->>Others: room.vote {id}
      E-->>C: room.vote.you {vote, voteView}
      E->>W: server.room.vote.finish
    end
  end
```

Разбор ветвлений:

| Ситуация | Поведение |
|---|---|
| Комната не найдена | слушатель молча выходит; клиент остаётся на странице без данных и тайтла |
| Пароль нужен | `room.wait.password` с `wrong: false` (пароля ещё не было) или `true` (неверный) |
| Пароль введён неверно 3 раза | клиент сам уходит на главную (`enterCountWrongPassword > 2`) |
| Пользователь нажал «Отмена» в prompt | клиент уходит на главную |
| Тот же `uid` уже в комнате с другого устройства | прежнее подключение выкидывается: комната получает `room.left.user`, само подключение — `room.kicked.you` |
| Тот же `uid` вернулся в течение 60/600 секунд | голос восстанавливается, старая запись удаляется; имя берётся из cookie либо из прежней записи |
| Владелец входит | `isOwner: true` независимо от пароля (`room.owner === uid`) |
| Раунд уже раскрыт, участник вошёл заново | в `room.parameters` приходят `revealed: true` и агрегат `summary`, стадию `result` и `clock` с фактически накопленным временем; клиент открывает результаты; в анонимном режиме агрегат есть, а чужих оценок в `users[]` нет |

## 3. Выход и обрыв связи

**Явный выход** (`room.leave`, вызывается из `beforeRouteLeave` перед уходом со страницы): у записи `connections.room_id` очищается, комната получает `room.left.user`, клиент выходит из группы `room:<hash>`, затем проверяется `server.room.vote.finish` (ушедший не должен блокировать финализацию).

**Обрыв соединения** (`server.socket.close`, `Listeners\Close`):

```mermaid
sequenceDiagram
  participant W as Шлюз
  participant Cl as Close
  participant DB as БД
  participant Room as Участники комнаты

  W->>Cl: handle(client_id)
  alt у подключения была комната
    Cl->>DB: запомнить комнаты этого подключения
    Cl->>DB: active = false
    Cl->>Room: room.user.disconnected {id}
    Cl->>W: Timer::add(60 c, либо 600 c если is_voted)
    Note over Cl: по истечении таймера
    Cl->>DB: удалить запись connections
    Cl->>Room: room.left.user {id}
    Cl->>W: server.room.vote.finish по каждой комнате
  else комната не была выбрана
    Cl->>DB: удалить запись сразу
  end
  Cl->>W: server.online.update
```

Особенности: пока идёт таймер, участник в интерфейсе показывается «отключённым» (серым), но его голос сохраняется. Таймер живёт в процессе BusinessWorker; при остановке шлюза таблица `connections` очищается целиком (`Listeners\Stop`).

## 4. Запирание «забытых» комнат

Шедулер (`app/Console/Kernel.php`) ежедневно в 04:15 запускает `rooms:lock-stale --days=7`:

1. выбираются комнаты без пароля со `updated_at` старше 7 дней;
2. комнаты, в которых есть активные подключения, пропускаются;
3. остальным ставится случайный пароль (`Str::random(16)`) напрямую через `DB::table`, чтобы не обновлять `updated_at`.

Владелец узнаёт пароль только из админки; вход владельца по `uid` пароль не требует. Ручная проверка: `docker compose exec -T app php artisan rooms:lock-stale --dry-run`.

## 5. Итог сценария

После входа клиент располагает полным состоянием комнаты и далее живёт на событиях; при перезагрузке страницы сценарий повторяется целиком, состояние восстанавливается из БД.

## Связанные документы

- Контракт сообщений и поля: `../modules/realtime-gateway.md`
- Данные и права: `../modules/rooms-tasks.md`
- Продолжение сценария: `voting.md`
