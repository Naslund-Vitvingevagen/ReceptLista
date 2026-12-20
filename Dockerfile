# Dockerfile för lokal utveckling (web-tjänsten i docker-compose.yml)
FROM php:8.4-cli

# PDO MySQL-drivrutin krävs för App\Db; unzip behövs av Composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && docker-php-ext-install pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

# Composer – från den officiella Composer-imagen i stället för
# "curl ... | php" (nedladdad kod som körs utan verifiering, docker:S8482).
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app
# Kopiera uttryckligen det som behövs vid bygget i stället för "COPY . /app"
# (rekursiv kopiering av hela build context, docker:S6470). Resten av koden
# kommer från bind-mounten .:/app i docker-compose.yml vid körning.
COPY composer.json composer.lock ./
COPY src ./src
COPY tests ./tests
RUN composer install --no-interaction

# Web Station motsvaras lokalt av PHP:s inbyggda server mot public/
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public"]
