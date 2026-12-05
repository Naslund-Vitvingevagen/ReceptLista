# Dockerfile för lokal utveckling (web-tjänsten i docker-compose.yml)
FROM php:8.4-cli

# PDO MySQL-drivrutin krävs för App\Db; unzip behövs av Composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && docker-php-ext-install pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

# Composer
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

WORKDIR /app
COPY . /app
RUN composer install --no-interaction

# Web Station motsvaras lokalt av PHP:s inbyggda server mot public/
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public"]
