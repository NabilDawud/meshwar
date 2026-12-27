# 1. Frontend Asset Build
FROM node:24-alpine AS frontend
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
RUN npm run build

# 2. Production Runner (PHP 8.4 + FrankenPHP)
FROM dunglas/frankenphp:1-php8.4-alpine AS runner

# Copy official Composer binary
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN install-php-extensions \
    pdo_mysql \
    bcmath \
    opcache \
    intl \
    zip \
    pcntl

WORKDIR /app

# Copy application files
COPY . .
COPY --from=frontend /app/public/build ./public/build
COPY Caddyfile /etc/caddy/Caddyfile

# Install production dependencies
ENV COMPOSER_ALLOW_SUPERUSER=1
# Alpine's unzip lets every user change the folders it unpacks
RUN composer install --no-dev --optimize-autoloader --no-interaction && \
    chmod -R go-w vendor

# A normal user runs the app. It can change only its two working folders and the web server's own two.
RUN chown -R www-data:www-data storage bootstrap/cache /config/caddy /data/caddy
USER www-data

ENV PORT=80
EXPOSE 80

# Startup: always run as production, ensure key, migrate database, optimize caches,
# run scheduled tasks in the background (deleting old positions), then boot server
CMD ["sh", "-c", "export APP_ENV=production; if [ -z \"$APP_KEY\" ]; then php artisan key:generate --force; fi && php artisan migrate --force && php artisan optimize && (php artisan schedule:work --quiet &) && frankenphp run --config /etc/caddy/Caddyfile"]



