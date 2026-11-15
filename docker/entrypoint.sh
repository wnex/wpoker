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

# зависимости ставим, если их нет или composer.lock новее установленного набора.
# Так старый vendor от другой версии фреймворка не подхватится, а обычный
# перезапуск контейнера не тратит время на composer.
need_install=0
[ ! -f vendor/autoload.php ] && need_install=1
[ ! -f vendor/composer/installed.json ] && need_install=1
if [ -f vendor/composer/installed.json ] && [ composer.lock -nt vendor/composer/installed.json ]; then
    need_install=1
fi

if [ "$need_install" = "1" ]; then
    echo "[entrypoint] composer install"
    if [ "${APP_OPTIMIZE:-0}" = "1" ]; then
        # прод: dev-пакеты (phpunit, psalm) не нужны
        composer install --no-interaction --prefer-dist --no-progress --no-dev
    else
        composer install --no-interaction --prefer-dist --no-progress
    fi
else
    echo "[entrypoint] зависимости актуальны, composer пропущен"
fi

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

# статика админки Orchid (js/css) — без неё /admin падает с "Mix manifest not found"
if [ ! -f public/vendor/orchid/mix-manifest.json ]; then
    echo "[entrypoint] публикация ассетов Orchid"
    php artisan orchid:publish --no-interaction || true
fi

if [ "${APP_OPTIMIZE:-0}" = "1" ]; then
    # прод: код между деплоями не меняется — кешируем всё разом
    echo "[entrypoint] php artisan optimize (config + routes + views)"
    php artisan optimize --no-interaction || true
else
    # дев: конфиг и маршруты кешируем всегда, шаблоны — только когда кеша нет
    echo "[entrypoint] кеширование конфига и маршрутов"
    php artisan config:cache --no-interaction || true
    php artisan event:cache --no-interaction || true
    php artisan route:cache --no-interaction || true
    if [ -z "$(ls -A storage/framework/views 2>/dev/null)" ]; then
        echo "[entrypoint] первая компиляция шаблонов"
        php artisan view:cache --no-interaction || true
    fi
fi

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

echo "[entrypoint] готово, запускаю: $*"
exec "$@"
