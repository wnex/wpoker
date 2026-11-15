#!/bin/sh
# Ждём, пока БД начнёт принимать соединения (для контейнера воркеров).
set -e

echo "[wait-for-db] ожидание ${DB_HOST:-db}:${DB_PORT:-3306}"
i=0
until php -r '
    try {
        new PDO("mysql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT"),
                getenv("DB_USERNAME"), getenv("DB_PASSWORD"));
    } catch (Throwable $e) { exit(1); }
' 2>/dev/null; do
    i=$((i + 1))
    [ "$i" -gt 60 ] && echo "[wait-for-db] не дождались, выходим" && exit 1
    sleep 2
done

echo "[wait-for-db] база доступна"

echo "[wait-for-db] ожидание vendor/autoload.php (composer install в контейнере app)"
i=0
while [ ! -f /var/www/html/vendor/autoload.php ]; do
    i=$((i + 1))
    [ "$i" -gt 150 ] && echo "[wait-for-db] так и не появился vendor, выходим" && exit 1
    sleep 2
done
echo "[wait-for-db] зависимости на месте"

exec "$@"
