#!/bin/sh
# Подготовка приложения перед запуском php-fpm.
# Всё идемпотентно: повторный старт ничего не ломает.
set -e

cd /var/www/html

# .env создаётся из примера, если его ещё нет
if [ ! -f .env ]; then
    cp .env.example .env
    echo "[entrypoint] .env создан из .env.example"
fi

# зависимости (в образе composer уже есть).
# Запускаем всегда: если lock уже удовлетворён, composer выходит за секунды,
# а вот старый vendor от другой версии фреймворка ломает приложение.
echo "[entrypoint] composer install"
composer install --no-interaction --prefer-dist --no-progress

if [ -z "$(grep '^APP_KEY=.\+' .env || true)" ]; then
    php artisan key:generate --no-interaction --force || true
fi

# ждём базу
echo "[entrypoint] ожидание БД ${DB_HOST:-db}:${DB_PORT:-3306}"
i=0
until php -r '
    try {
        new PDO("mysql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT"),
                getenv("DB_USERNAME"), getenv("DB_PASSWORD"));
    } catch (Throwable $e) { exit(1); }
' 2>/dev/null; do
    i=$((i + 1))
    [ "$i" -gt 60 ] && echo "[entrypoint] БД недоступна, выходим" && exit 1
    sleep 2
done

echo "[entrypoint] миграции"
php artisan migrate --force --no-interaction

[ -d public/storage ] || php artisan storage:link || true

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

echo "[entrypoint] готово, запускаю: $*"
exec "$@"
