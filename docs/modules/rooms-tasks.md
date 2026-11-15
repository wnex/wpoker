# Подсистема: комнаты, задачи и голосование

> Состояние на 2026-11-15. Домен приложения: данные, правила, права. Транспорт — в `realtime-gateway.md`.

## Назначение

Хранить комнаты и их задачи, определять владельца, вести одну активную задачу, принимать голоса участников и фиксировать итоговую оценку. Все изменения приходят из слушателей WebSocket-событий или из админки Orchid.

## Расположение реализации

| Что | Файлы |
|---|---|
| Адаптеры socket-запросов | `app/Http/Controllers/{Rooms,Tasks,News,Captcha}Controller.php` |
| Правила работы с данными | `app/Repositories/{RoomsRepository,TasksRepository}.php` + интерфейсы, привязка в `app/Providers/AppServiceProvider.php` |
| Модели и схема | `app/Models/{Rooms,Tasks,Connections,News}.php`, `database/migrations/*` |
| Стадии комнаты | `app/Enums/StagesOfRoom.php` (`wait = 0`, `vote = 1`, `result = 2`) |
| Действия реального времени | `app/Listeners/Room/*` |
| Запирание «забытых» комнат | `app/Console/Commands/LockStaleRooms.php`, расписание в `app/Console/Kernel.php` |

## Данные

**`rooms`** — комната: `name` (50), `hash` (UUID, уникальный, маршрутный ключ `/room/{hash}`), `stage`, `owner` (uid владельца, 64), `password` (50, nullable), `cardset` (JSON, nullable), `active_task_id` (FK на `tasks`, `ON DELETE SET NULL`), `created_at/updated_at`.
Значения `cardset`: либо `{name: "<название>"}` для встроенного набора, либо `{name: "Custom", cards: [{point, view, color}, ...]}` для своего.

**`tasks`** — задача: `text`, `order` (маленькое число, порядок в списке), `room_id` (FK на `rooms`, `ON DELETE CASCADE`), `story_point` (строка 50, nullable), `story_point_view` (строка 50, nullable). Оценка хранится строкой, чтобы допускать подписи вида `1/2`, `?`, `skipped`.

**`connections`** — подключение (реестр присутствия): `id` (client_id шлюза, строка 20), `uid` (64), `room_id` (hash комнаты, 36; пустая строка = вне комнаты), `name` (150), `active` (bool), `vote` (JSON), `data` (JSON). Внешних ключей нет.

Схема `vote` (задаётся при создании записи в `Connections::boot()`):

```json
{"is_voted": false, "has_vote": true, "value": null, "view": null}
```

- `has_vote` — право голосовать (можно выключить участнику или себе);
- `is_voted` — проголосовал ли (используется при восстановлении сессии);
- `value` / `view` — числовая оценка и её подпись.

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
| Старт/сброс голосования, подтверждение оценки, переупорядочивание задач, кик | `room->clientIsOwner($client_id)` | `Room\VoteStart`, `VoteReset`, `TaskApprove`, `TaskUpdateAll`, `UserKick` |
| Переголосование | **не проверяется** | `Room\Revote` |
| Право голоса другого участника | либо сам участник, либо владелец | `Room\UserToggleHasVote` |
| Вход по паролю | сравнение строк, владелец входит без пароля | `Room\Enter` |

## Потенциальные последствия изменений

- **Схема `vote`**: её читают `Close`, `Enter`, `Vote`, `VoteReset`, `Revote`, `VoteFinish`, `UserToggleHasVote`, `Rooms::getRoomUsers` и клиент (`UsersList`, `Cards`, `Room.vue`). Изменение структуры JSON затрагивает все эти точки сразу.
- **`story_point` как строка**: сортировка и подсчёт суммы выполняются на клиенте (`TaskList.vue`), сервер чисел не считает. Введение числового поля потребует правок в обоих местах.
- **`active_task_id` и порядок задач**: тесно связаны — `getNextTask()` зависит от `order` и `story_point`, поэтому любые изменения списка задач в середине голосования перезапускают голосование (`TaskUpdateAll`, `TasksRepository::delete`).
- **`connections.room_id` = `hash` комнаты, а не её `id`**: смена формата ключа комнаты сломает рассылку, восстановление сессии и подсчёт онлайна.
- **Записи подключений не каскадятся**: правки жизненного цикла комнат стоит проверять на наличие «висячих» строк `connections` (см. `../TECHNICAL_DEBT.md`).

## Тесты

- `tests/Unit/RoomsControllerTest.php` — `create`, `delete`, `get` (в том числе без `owner`) на моках репозитория.
- `tests/Unit/TasksControllerTest.php` — `create`, `update`, `delete`, `get` с проверкой состава аргументов.

```bash
docker compose exec -T app vendor/bin/phpunit --testsuite Unit
```

## Связанные документы

- Контракт сообщений: `realtime-gateway.md`
- Сценарии: `../workflows/room-lifecycle.md`, `../workflows/voting.md`
- Админка над этими данными: `admin-orchid.md`
- Известные проблемы (пароль в открытом виде, отсутствие прав на `revote`, висячие подключения): `../TECHNICAL_DEBT.md`
