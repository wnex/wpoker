# Подсистема: админка (Laravel Orchid, `/admin`)

> Состояние на 2026-11-15. Единственная часть приложения с настоящей аутентификацией и ролями.

## Назначение

Дать администратору доступ к данным игры и к новостям: список комнат с задачами, список задач, подключения (диагностика онлайна), публикация новостей, пользователи и роли для входа в саму админку. Админка не участвует в игровой логике: она читает и правит те же таблицы.

## Расположение реализации

| Что | Файлы |
|---|---|
| Маршруты | `routes/platform.php` |
| Провайдер, меню, права | `app/Orchid/PlatformProvider.php` |
| Экраны | `app/Orchid/Screens/**` (`PlatformScreen`, `Rooms/*`, `Tasks/*`, `News/*`, `Connections/*`, `User/*`, `Role/*`) |
| Компоновки и фильтры | `app/Orchid/Layouts/**`, `app/Orchid/Filters/RoleFilter.php`, `app/Orchid/Presenters/UserPresenter.php` |
| Модели/таблицы | `app/Models/{Rooms,Tasks,Connections,News}.php`, `app/User.php`, миграции Orchid (`database/migrations/2015_*_create_orchid_*`, `2017_*_create_notifications_table`) |
| Статика админки | `public/vendor/orchid` (публикуется командой `php artisan orchid:publish`, это делает `docker/entrypoint.sh`) |

## Разделы меню

| Раздел | Экран | Что показывает и делает |
|---|---|---|
| **Обзор** (`platform.main`) | `PlatformScreen` | метрики: комнаты, задачи, новости, «сейчас в сети» (активные подключения); таблица 8 последних активных комнат; ссылки «Открыть сайт» и «Новая новость» |
| **Комнаты** (`platform.rooms`) | `RoomListScreen`, `RoomEditScreen` | список с фильтрами и сортировкой (id, название, ссылка-`hash`, этап, владелец, число задач, дата); редактирование названия, владельца (UUID) и активной задачи, таблица задач комнаты, удаление комнаты вместе с задачами с подтверждением |
| **Задачи** (`platform.tasks`) | `TaskListScreen`, `TaskEditScreen` | список и правка задач |
| **Новости** (`platform.news`) | `NewsListScreen`, `NewsEditScreen` | список, создание, редактирование и удаление новостей (их читает страница `/news`) |
| **Подключения** (`platform.connections`) | `ConnectionListScreen` | записи таблицы `connections`: client_id, uid, комната, имя, активность, голос — основной инструмент диагностики «кто сейчас где» |
| **Пользователи / Роли** (`platform.systems.*`) | экраны Orchid | учётные записи и роли админки; в меню скрыты за правами `platform.systems.users` / `platform.systems.roles` |

Права объявлены в `app/Orchid/PlatformProvider.php::permissions()` (`platform.systems.roles`, `platform.systems.users`); экран обзора требует `platform.index`.

## Аутентификация и пользователи

- Вход — по e-mail и паролю с использованием штатных таблиц Orchid (`users`, `roles`, `role_users`), сессии Laravel, CSRF.
- Первый администратор создаётся командой `docker compose exec -T app php artisan orchid:admin` (или `php artisan orchid:admin` вне docker).
- **Только админка защищена**: игровая часть работает без учётных записей (см. `../decisions/ADR-0005-uid-cookie-identity.md`). Администратор видит все комнаты независимо от `owner`.

## Ограничения и особенности

1. **Админка читает те же таблицы, что игровой шлюз.** Правка комнаты или удаление задачи из админки не рассылает socket-события — участники комнаты узнают об изменении только после перезагрузки/повторного входа. Это не ошибка, но важное следствие: админка меняет данные в обход шины.
2. **Удаление комнаты в админке** удаляет задачи явно и затем комнату (`RoomEditScreen::remove`), при этом записи `connections` остаются.
3. **Публикация ассетов** нужна при первом старте или после обновления Orchid: `php artisan orchid:publish`. Без неё `/admin` отдаёт ошибку про отсутствующий манифест Orchid.
4. **Кеши мешают в разработке**: при `config:cache`/`route:cache` правки маршрутов и провайдера видны только после `php artisan optimize:clear` (в проде — после перезапуска контейнера).
5. **Русские подписи добавлены частично**: меню и основные экраны на русском, а часть подписей берётся из словарей Orchid (`Users`, `Roles`, `Access Controls`, `System`).
6. `app/Orchid/Presenters/UserPresenter.php` использует `str()` из Laravel — зависимость от версии фреймворка здесь уже ломала вывод (см. историю коммитов), при обновлении Laravel проверяй презентер.

## Проверка

```bash
docker compose exec -T app php artisan route:list --except-vendor   # маршруты admin/*
docker compose exec -T app php artisan orchid:admin                 # создание администратора
docker compose exec -T app php artisan orchid:publish               # публикация ассетов
```

## Связанные документы

- Контекст системы: `../architecture/system-context.md`
- Решение по админке: `../decisions/ADR-0004-orchid-instead-of-filament.md`
- Данные, которые она показывает: `rooms-tasks.md`, `realtime-gateway.md`
