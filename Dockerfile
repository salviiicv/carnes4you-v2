# syntax=docker/dockerfile:1

ARG PHP_VERSION=8.4

# ============================================================ base
# PHP-FPM + Nginx para producción (usuario sin privilegios, HTTP en el puerto 8080)
FROM serversideup/php:${PHP_VERSION}-fpm-nginx AS base

USER root
# Extensiones necesarias para Filament y la generación de documentos PDF
RUN install-php-extensions intl gd
USER www-data

# ============================================================ 1. dependencias de PHP
FROM base AS vendor

WORKDIR /var/www/html

COPY --chown=www-data:www-data composer.json composer.lock ./

# Sin paquetes de desarrollo ni scripts (el código de la aplicación aún no está copiado)
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --prefer-dist

# ============================================================ 2. estilos y JavaScript (Vite + Tailwind)
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY vite.config.js ./
COPY resources ./resources

# Tailwind también busca clases en las vistas de Laravel (la paginación está en vendor)
COPY --from=vendor /var/www/html/vendor ./vendor

RUN npm run build

# ============================================================ 3. imagen final
FROM base AS production

WORKDIR /var/www/html

ENV APP_ENV=production \
    PHP_OPCACHE_ENABLE=1

COPY --chown=www-data:www-data --from=vendor /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build
# Directorio de fuentes y caché de DomPDF
RUN mkdir -p storage/fonts

# Se prepara el autoload y los recursos de Filament. La clave de aplicación de aquí es
# temporal y solo existe durante este paso: la real llega al arrancar, desde el .env del servidor.
RUN export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')" \
    && composer dump-autoload --no-dev --optimize --no-scripts --no-interaction \
    && php artisan package:discover --ansi \
    && php artisan filament:assets --ansi