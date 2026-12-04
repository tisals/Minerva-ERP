# syntax=docker/dockerfile:1
#
# Nubicta - imagen de desarrollo (Docker Desktop)
#
# Build unico: Node compila los assets y Composer instala las dependencias
# PHP dentro de la propia imagen. No hace falta Node, Composer, PHP ni vendor/
# en el host: el contenedor lleva todo.
#
# Etapas:
#   1. php-base -> php:8.3 + extensiones PHP + composer
#   2. assets   -> node:20  : npm ci && npm run build  (public/build)
#   3. vendor   -> php-base : composer install (vendor/)
#   4. runtime  -> php-base : app + vendor + assets + Chromium (PDF)
#
# La etapa de Composer usa la MISMA imagen y las MISMAS extensiones que el
# runtime a proposito: composer:2 oficial es Alpine y no trae gd/zip/intl,
# con lo cual el platform check de composer.lock fallaria.

# =============================================================================
# Etapa base - PHP 8.3 con las extensiones que pide el proyecto
# =============================================================================
FROM php:8.3-cli-bookworm AS php-base

# gd  -> necesita libpng/libjpeg/libfreetype
# intl-> necesita libicu
# zip -> necesita libzip
# Las extensiones que faltan en php:8.3-cli-bookworm (verificado con php -m):
# ya vienen ctype, curl, dom, fileinfo, iconv, json, mbstring, openssl,
# pdo_sqlite, SimpleXML, tokenizer, xml y Zend OPcache. Faltan estas seis.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libicu-dev \
        libzip-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        ca-certificates \
        curl \
        git \
        unzip \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        gd \
        intl \
        pcntl \
        pdo_mysql \
        zip \
    && rm -rf /var/lib/apt/lists/*

# El binario de composer es un phar: funciona sobre cualquier PHP.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_MEMORY_LIMIT=-1


# =============================================================================
# Etapa assets - Vite
# =============================================================================
FROM node:20-bookworm-slim AS assets

WORKDIR /app

# Primero las dependencias: esta capa se cachea mientras no cambien los locks.
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund

# Solo lo que Vite necesita. public/ entra para que el plugin de fuentes
# (bunny) y el manifest se generen con el destino correcto.
COPY vite.config.js ./
COPY resources/ ./resources/
COPY public/ ./public/

# Genera public/build (JS, CSS, assets y las fuentes Nunito Sans).
# Las fuentes se descargan de bunny.net: el build necesita salida a internet.
RUN npm run build


# =============================================================================
# Etapa vendor - dependencias PHP
# =============================================================================
FROM php-base AS vendor

WORKDIR /app

# Capa cacheada: solo se rehace si cambian composer.json / composer.lock.
COPY composer.json composer.lock ./
RUN composer install \
    --no-interaction \
    --prefer-dist \
    --no-scripts \
    --no-autoloader

# Codigo de la app y autoloader optimizado. Se copia .env.example porque los
# scripts de post-autoload-dump (package:discover) arrancan Laravel y
# necesitan una config valida.
COPY . .
RUN cp .env.example .env \
    && composer dump-autoload --optimize \
    && rm -f .env


# =============================================================================
# Etapa runtime - app + assets + Chromium
# =============================================================================
FROM php-base AS runtime

# Chromium genera los PDF de facturas, recibos, nomina y reportes
# (App\Services\Reports\TablePdf lo invoca por Symfony\Process).
# El path por defecto que usa el codigo es /usr/bin/chromium, que es
# exactamente donde lo deja el paquete `chromium` de Debian bookworm.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        chromium \
        fonts-liberation \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# Codigo de la app primero; vendor y los assets entran despues y pisan.
COPY . .

COPY --from=vendor /app/vendor ./vendor

# public/ entero desde la etapa de Node: incluye public/build y las fuentes.
COPY --from=assets /app/public ./public

# Config optima para CLI (Laravel corre por CLI: server, horizon, schedule).
RUN { \
        echo 'memory_limit=512M'; \
        echo 'upload_max_filesize=32M'; \
        echo 'post_max_size=32M'; \
        echo 'max_execution_time=120'; \
        echo 'date.timezone=America/Bogota'; \
    } > "$PHP_INI_DIR/conf.d/99-nubicta.ini" \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache

# Regenera el autoloader y el manifiesto de paquetes dentro de la imagen final:
# bootstrap/cache/ llega vacio del contexto porque esta en .gitignore.
# El .env de ejemplo es solo para que artisan arranque en tiempo de build;
# en runtime el contenedor recibe el .env real montado desde el host.
RUN cp .env.example .env \
    && composer dump-autoload --optimize \
    && php artisan package:discover --ansi \
    && rm -f .env

# Enlaza public/storage -> storage/app/public (logos de empresa y adjuntos).
# No es critico si falla: se puede repetir con php artisan storage:link.
RUN cp .env.example .env \
    && (php artisan storage:link --force || echo "aviso: storage:link no pudo ejecutarse") \
    && rm -f .env

ENV APP_ENV=local

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
