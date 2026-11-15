FROM php:8.5-cli

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        curl \
        unzip \
        libicu-dev \
        libzip-dev \
        libonig-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        mbstring \
        intl \
        pcntl \
        bcmath \
        zip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# ждём базу, прежде чем поднимать воркеры
COPY docker/wait-for-db.sh /usr/local/bin/wait-for-db
RUN sed -i 's/$//' /usr/local/bin/wait-for-db && chmod 0755 /usr/local/bin/wait-for-db

WORKDIR /var/www/html
