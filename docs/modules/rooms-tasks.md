# Подсистема: комнаты, задачи и голосование

> Состояние на 2026-11-15. Домен приложения: данные, правила, права. Транспорт — в `realtime-gateway.md`.

## Назначение

Хранить комнаты и их задачи, определять владельца, вести одну активную задачу, принимать голоса участников и фиксировать итоговую оценку. Все изменения приходят из слушателей WebSocket-событий или из админки Orchid.

## Расположение реализации

| Что | Файлы |
|---|---|
| Адаптеры socket-запросов | `app/Http/Controllers/{Rooms,Tasks,News,Captcha,Stats}Controller.php` |
| Правила работы с данными | `app/Repositories/{RoomsRepository,TasksRepository}.php` + интерфейсы, привязка в `app/Providers/AppServiceProvider.php` |
| Модели и схема | `app/Models/{Rooms,Tasks,Connections,News}.php`, `database/migrations/*` |
| Расчёт статистики, рекордов и инсайтов | `app/Services/RoomStats.php` |
| Правила командных событий | `app/Services/TeamEvents.php` |
| Стадии комнаты | `app/Enums/StagesOfRoom.php` (`wait = 0`, `vote = 1`, `result = 2`) |
| Действия реального времени | `app/Listeners/Room/*` |
| Запирание «забытых» комнат | `app/Console/Commands/LockStaleRooms.php`, расписание в `app/Console/Kernel.php` |

## Данные

**`rooms`** — комната: `name` (50), `hash` (UUID, уникальный, маршрутный ключ `/room/{hash}`), `stage`, `owner` (uid владельца, 64), `password` (50, nullable), `cardset` (JSON, nullable), `settings` (JSON, nullable), `active_task_id` (FK на `tasks`, `ON DELETE SET NULL`), `created_at/updated_at`.
Значения `cardset`: либо `{name: "<название>"}` для встроенного набора, либо `{name: "Custom", cards: [{point, view, color}, ...]}` для своего.
Ключи `settings`: `anonymous` — запрошенный владельцем режим анонимного голосования; `anonymous_active` — режим, применённый к текущему раунду (копируется из `anonymous` в `VoteStart`, поэтому настройка действует со следующего раунда); `events` — показывать ли командные события (по умолчанию `true`). Чтение и запись — через `Rooms::setting()`, `Rooms::setSetting()`.

**`tasks`** — задача: `text`, `order` (маленькое число, порядок в списке), `room_id` (FK на `rooms`, `ON DELETE CASCADE`), `story_point` (строка 50, nullable), `story_point_view` (строка 50, nullable), `reactions` (JSON, nullable), `rounds` (JSON, nullable). Оценка хранится строкой, чтобы допускать подписи вида `1/2`, `?`, `skipped`; `reactions` и `rounds` наружу не отдаются (`$hidden`), клиент видит только производный счётчик `reaction_counts`.

**`connections`** — подключение (реестр присутствия): `id` (client_id шлюза, строка 20), `uid` (64), `room_id` (hash комнаты, 36; пустая строка = вне комнаты), `name` (150), `active` (bool), `vote` (JSON), `data` (JSON). Внешних ключей нет.

Схема `vote` (задаётся при создании записи в `Connections::boot()`):

```json
{"is_voted": false, "has_vote": true, "value": null, "view": null}
```

- `has_vote` — право голосовать (можно выключить участнику или себе);
- `is_voted` — проголосовал ли (используется при восстановлении сессии);
- `value` / `view` — числовая оценка и её подпись.

## Раунды голосования, анонимность и реакции

Три механизма, добавленные расширением 2026-11-15 (ADR-0007); все данные — в уже описанных таблицах.

**Раунд** — один цикл голосования по задаче. Хранится в `tasks.rounds` (JSON-массив, не более `Tasks::ROUNDS_LIMIT` = 50 последних записей, поля: `started`, `revealed`, `voters`, `counts` (`view → n`), `points` (`view → point`), `average`, `cancelled`, `ended` (при отмене), `approved`, `approved_point`, `approved_view`, `events`). Заполняется методами модели `Tasks`: `openRound()` (в `VoteStart` и `Revote`), `revealRound()` (в `VoteFinish`, **только при первом раскрытии** — повторная отправка голоса после раскрытия `room.vote` снимок не перезаписывает), `closeRound()` (в `TaskApprove` с оценкой, в `VoteReset`/`Revote` — как отмена; закрытый раунд нельзя повторно раскрыть, подтвердить или отменить), `markEvent()` (сработавшие командные события — защита от повторов). Отдельной таблицы раундов нет: статистика считается из `tasks` функцией `RoomStats::build()`.

**Раунд восстанавливается на месте.** Если у активной задачи записи раунда нет (комната начала голосование до появления раундов, или активная задача была поставлена старым кодом), `VoteFinish` перед раскрытием открывает раунд сам — `openRound(false)`, то есть без времени старта. Без этого раскрывать было бы некуда записывать: агрегат `summary` оставался пустым, и клиент показывал «нет статистики» и не давал владельцу подтвердить оценку. Для такого раунда время голосования неизвестно (`started` = `null`), но интервал обсуждения учитывается, если обе его границы записаны. Неполная задача не участвует в средних и рекордах времени.

**Статистика времени** суммирует голосование (от `started` до `revealed`, отмены или пропуска) и обсуждение (от `revealed` до `approved` или `ended`) по всем сохранённым раундам. При переголосовании конец старого и старт нового раунда записываются вместе. Пауза после закрытия раунда до следующего старта не входит в сумму; внутри открытого раунда время идёт до записанной границы, даже если клиент отключился. Неизвестные или противоречивые интервалы помечаются, а не заменяются нулём. Длительность не является признаком простоя. Доля переголосований считается по оценённым задачам с раскрытыми раундами, из них повторное голосование — два и более раскрытия.

**Анонимное голосование** обеспечивается сервером: при `rooms.settings.anonymous_active` = true чужие оценки не покидают сервер — `VoteFinish` рассылает `room.vote.final` без `vote`/`voteView` и с агрегатом `summary`, `Enter` не отдаёт оценки даже в стадии `result`, агрегат приходит в `room.parameters`. Своя оценка (`room.vote.you`) видна автору в обоих режимах; владелец не получает отдельной ветки — payload один для всех. Переключение настройки применяется со следующего раунда (`anonymous_active` фиксируется в `Rooms::startVoteRound()` при открытии каждого раунда), поэтому ранее скрытые оценки не раскрываются.

**Реакции** — `tasks.reactions` как карта `код → [uid, …]` (коды `Tasks::REACTIONS`: `think`, `risk`, `research`, `clear`). Переключение — `Tasks::toggleReaction()` (один `uid` не более одного раза на код), обработка — `app/Listeners/Room/ReactionToggle.php`, наружу уходят только счётчики (`reaction_counts`) и собственные коды автора (приватное `room.task.reactions.you`).

## Правила и инварианты

1. **Владелец комнаты** — тот, чей `uid` записан в `rooms.owner`. Проверки в коде:
   - `Rooms::isOwner($uid)` — сравнение строк (используют репозитории, куда `uid` приходит из сообщения);
   - `Rooms::clientIsOwner($client_id)` — проверка «это подключение принадлежит uid владельца» через `connections` (используют слушатели реального времени — им доступен только `client_id`).
2. **`hash` генерируется при создании** комнаты: `trim(file_get_contents('/proc/sys/kernel/random/uuid'))` в `Rooms::boot()`. Формат — UUID v4 (`36` символов, уникальный индекс).
3. **Одна активная задача на комнату** (`active_task_id`). Следующая задача — первая по `order` среди задач без `story_point` (`Rooms::getNextTask()`); если таких нет, возвращается пустая модель с `id = null`.
4. **Порядок задач** — поле `order` (с 1), переупорядочивание приходит от клиента (`room.task.update.all`) и применяется только владельцем.
5. **Голос хранится на подключении**, а не на uid: при переподключении он переносится (`Room\Enter`).
6. **Подсчёт при финализации** (`Room\VoteFinish`): среди подключений комнаты берутся те, у кого `has_vote = true`; если все они имеют непустой `value` и таких больше нуля — рассылается `room.vote.final`.
7. **Клонирование комнаты** копирует `cardset` и `password` (задачи не копируются) — `RoomsRepository::create`.
8. **Удаление комнаты** удаляет задачи каскадом на уровне схемы; записи подключений не удаляются (внешних ключей у `connections` нет).
9. **Запирание «забытых» комнат:** ежедневно в 04:15 `rooms:lock-stale --days=7` ставит случайный пароль (`Str::random(16)`) комнатам, у которых нет пароля, `updated_at` старше 7 дней и в которых нет активных подключений. Запись выполняется через `DB::table(...)`, чтобы Eloquent не обновил `updated_at` (иначе комната снова выглядела бы «свежей»). Владелец входит без пароля по `uid`.

## Потоки данных

```mermaid
flowchart LR
  subgraph client["Клиент"]
    uiHome["Home.vue: свои комнаты"]
    uiRoom["Room.vue: комната, задачи, голос"]
  end
  subgraph srv["Сервер"]
    router["SocketRouter → Controllers"]
    rooms["RoomsRepository / TasksRepository"]
    listeners["Listeners\Room\*"]
    models["Models: Rooms, Tasks, Connections"]
    db[("MySQL")]
  end
  uiHome -- "room.get/create/update/delete/rebind" --> router --> rooms
  uiRoom -- "task.get/create/update/delete" --> router --> rooms
  router --> rooms --> models --> db
  uiRoom -- "room.enter/vote/task.*/chat.*" --> listeners --> models
  listeners --> rooms
  db --> models --> listeners
```

## Права: что где проверяется

| Действие | Проверка | Где |
|---|---|---|
| Изменение/удаление задачи | `task->room->isOwner($params['user'])` | `TasksRepository::update/delete` |
| Создание задачи | комната по `owner` + `hash` | `TasksRepository::create` |
| Обновление/удаление/клонирование комнаты | `room->isOwner($params['owner'])` | `RoomsRepository::update/delete`, `create` |
| `room.rebind` | владение проверяется косвенно: перепривязываются комнаты с `owner = params.owner` | `RoomsController::rebind` |
| Переголосование | `room->clientIsOwner($client_id)` | `Room\Revote` |
| Старт/сброс голосования, подтверждение оценки, переупорядочивание задач, кик | `room->clientIsOwner($client_id)` | `Room\VoteStart`, `VoteReset`, `TaskApprove`, `TaskUpdateAll`, `UserKick` |
| Изменение настроек комнаты (анонимность, события) | `room->isOwner($params['owner'])` | `RoomsRepository::update` |
| Реакция на задачу | участник комнаты (`connections.room_id` = hash комнаты) | `Room\ReactionToggle` |
| Статистика комнаты | знание `hash` (любой участник) | `StatsController::get` |
| Право голоса другого участника | либо сам участник, либо владелец | `Room\UserToggleHasVote` |
| Вход по паролю | сравнение строк, владелец входит без пароля | `Room\Enter` |

## Потенциальные последствия изменений

- **Схема `vote`**: её читают `Close`, `Enter`, `Vote`, `VoteReset`, `Revote`, `VoteFinish`, `UserToggleHasVote`, `Rooms::getRoomUsers` и клиент (`UsersList`, `Cards`, `Room.vue`). Изменение структуры JSON затрагивает все эти точки сразу.
- **`story_point` как строка**: сортировка и подсчёт суммы выполняются на клиенте (`TaskList.vue`), сервер чисел не считает, кроме `RoomStats` (там числовые агрегаты включаются только для числовых наборов карт, `numeric_points`).
- **`active_task_id` и порядок задач**: тесно связаны — `getNextTask()` зависит от `order` и `story_point`, поэтому любые изменения списка задач в середине голосования перезапускают голосование (`TaskUpdateAll`, `TasksRepository::delete`). Перезапуск идёт через `Rooms::startVoteRound()`, которая заодно открывает новый раунд.
- **`connections.room_id` = `hash` комнаты, а не её `id`**: смена формата ключа комнаты сломает рассылку, восстановление сессии и подсчёт онлайна.
- **Записи подключений не каскадятся**: правки жизненного цикла комнат стоит проверять на наличие «висячих» строк `connections` (см. `../TECHNICAL_DEBT.md`).
- **`tasks.rounds` и `tasks.reactions`**: оба поля скрыты при сериализации модели (`$hidden`); любое новое место, отдающее задачу клиенту, автоматически безопасно, но и «сырых» раундов в payload не будет — нужен явный выбор полей.
- **Анонимность**: единственная точка, где оценки уходят в комнату, — `VoteFinish`; добавление нового сообщения с оценками обязано проверять `Rooms::roundIsAnonymous()`.

## Тесты

- `tests/Unit/RoomsControllerTest.php` — `create`, `delete`, `get` (в том числе без `owner`), проброс `settings` в репозиторий.
- `tests/Unit/TasksControllerTest.php` — `create`, `update`, `delete`, `get` с проверкой состава аргументов.
- `tests/Unit/StatsControllerTest.php` — `stats.get`: ответ сервиса, ненайденная комната, отсутствие параметра.
- `tests/Unit/Models/VoteRoundsTest.php` — жизненный цикл раунда: открытие, неизменяемость снимка раскрытия, подтверждение/отмена, лимит раундов, метки событий, отсутствие атрибуции в `roundSummary()`.
- `tests/Unit/Models/TaskReactionsTest.php` — переключение реакций, запрет повторов, свои реакции, отсутствие `uid` в сериализации задачи.
- `tests/Unit/Services/RoomStatsTest.php` — агрегаты, суммы по раундам, длительные и неполные задачи, нечисловые наборы, рекорды (включая ничьи), инсайты и их минимальные выборки.
- `tests/Unit/Services/TeamEventsTest.php` — семь правил событий, приоритет «одно событие на задачу», защита от повторов, отключение настройкой.

```bash
docker compose exec -T app vendor/bin/phpunit --testsuite Unit
```

## Связанные документы

- Контракт сообщений: `realtime-gateway.md`
- Сценарии: `../workflows/room-lifecycle.md`, `../workflows/voting.md`
- Админка над этими данными: `admin-orchid.md`
- Решение по хранению раундов и настроек: `../decisions/ADR-0007-rounds-and-settings-in-json.md`
- Известные проблемы (пароль в открытом виде, висячие подключения): `../TECHNICAL_DEBT.md`
