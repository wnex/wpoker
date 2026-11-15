# Документация проекта Planning Poker (wPoker)

Указатель: что искать в каком документе. Содержимое самих документов здесь не повторяется.

| Вопрос | Документ |
|---|---|
| Что это за продукт, для кого, какие возможности и ограничения | [`PRODUCT.md`](PRODUCT.md) |
| Как устроено приложение в целом: стиль, подсистемы, потоки данных, хранение | [`ARCHITECTURE.md`](ARCHITECTURE.md) |
| Что за пределами системы: пользователи, БД, reCAPTCHA, метрика, прокси, TLS | [`architecture/system-context.md`](architecture/system-context.md) |
| Какие процессы и внутренние компоненты существуют и как связаны | [`architecture/components.md`](architecture/components.md) |
| Как работает WebSocket-шлюз, шина событий и контракт сообщений | [`modules/realtime-gateway.md`](modules/realtime-gateway.md) |
| Комнаты, задачи, голосование: модели, репозитории, права, жизненный цикл | [`modules/rooms-tasks.md`](modules/rooms-tasks.md) |
| Vue-приложение: сокет-клиент, страницы, компоненты, состояние в браузере | [`modules/frontend-spa.md`](modules/frontend-spa.md) |
| Как устроены языки интерфейса en/ru и переводы | [`modules/i18n.md`](modules/i18n.md) |
| Админка Orchid: разделы, доступ, публикация ассетов | [`modules/admin-orchid.md`](modules/admin-orchid.md) |
| Сценарий «создание комнаты → вход → выход/переподключение» | [`workflows/room-lifecycle.md`](workflows/room-lifecycle.md) |
| Сценарий «голосование → подтверждение → следующая задача» | [`workflows/voting.md`](workflows/voting.md) |
| Почему приняты ключевые решения и заменялись ли они | [`decisions/`](decisions/) (ADR-0001 … ADR-0007) |
| Что известно про долг, риски и ограничения текущей реализации | [`TECHNICAL_DEBT.md`](TECHNICAL_DEBT.md) |
| Какие возможности планируется добавить и как именно (этап 1: анализ и проект) | [`plans/room-insights-plan.md`](plans/room-insights-plan.md) |
| Как разворачивать, порты, переменные окружения, команды | [`../README.md`](../README.md) |
| Правила работы агентов: навигация, ограничения, команды | [`../AGENTS.md`](../AGENTS.md) |
| Инженерные правила и правила сопровождения документации | [`../.agents/rules/`](../.agents/rules/) |
| Тренажёр понимания архитектуры (запускается вручную) | [`../.agents/skills/architecture-training/SKILL.md`](../.agents/skills/architecture-training/SKILL.md) |

## Состояние документации

- Все документы описывают состояние репозитория на 2026-11-15 (коммит `e2358cf`), проверенное по коду и по работающему docker-стеку (PHP 8.5.12, Laravel 13.42.0). Исключение — [`plans/room-insights-plan.md`](plans/room-insights-plan.md): это план развития, а не описание текущего состояния; он помечен как неутверждённый, и код по нему не изменялся.
- Диаграммы — Mermaid внутри документов; отдельных файлов диаграмм нет намеренно.
- Раздел «планы развития» в `PRODUCT.md` не содержит выдуманных требований: он описывает текущее состояние и явно помечает, что конкретные планы в репозитории не зафиксированы.
- При изменении кода обновляй только затронутые документы — порядок изложен в [`.agents/rules/documentation.md`](../.agents/rules/documentation.md).
- Навык `architecture-training` подключён к Hermes ссылкой на каталог репозитория (`%LOCALAPPDATA%\hermes\skills\projects\architecture-training` → `.agents/skills/architecture-training`), поэтому в Hermes он виден как навык с этим именем; источник истины — файл в репозитории.
