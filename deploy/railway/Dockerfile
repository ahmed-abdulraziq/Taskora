# syntax=docker/dockerfile:1

# Taskora in one container, for Railway (docs/railway.md): the web server,
# the queue worker, the scheduler and live updates (Reverb), all kept
# running by Supervisor. Build it from the repository's root:
#   docker build -f deploy/railway/Dockerfile .

# Ubuntu's own PHP 8.3, the version the tests run on.
FROM ubuntu:24.04 AS base

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates nginx-light supervisor tzdata unzip \
        php8.3-cli php8.3-fpm php8.3-bcmath php8.3-curl php8.3-gd php8.3-intl \
        php8.3-mbstring php8.3-mysql php8.3-xml php8.3-zip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# The front end's build runs artisan (Wayfinder), so it needs both PHP
# and Node.
FROM base AS build

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

ENV COMPOSER_ALLOW_SUPERUSER=1

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund

COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction

# Live updates share the site's address, so only the key is built in. It
# is public: every browser gets it. The secret is REVERB_APP_SECRET.
ENV VITE_APP_NAME=Taskora VITE_REVERB_APP_KEY=taskora VITE_REVERB_SCHEME=https
RUN npm run build && rm -rf node_modules

FROM base

COPY deploy/railway/php.ini /etc/php/8.3/fpm/conf.d/99-taskora.ini
COPY deploy/railway/php.ini /etc/php/8.3/cli/conf.d/99-taskora.ini
COPY deploy/railway/php-fpm.conf /etc/php/8.3/fpm/php-fpm.conf
COPY deploy/railway/nginx.conf /etc/nginx/taskora.conf
COPY deploy/railway/supervisord.conf /etc/supervisor/supervisord.conf
COPY --chmod=755 deploy/railway/start.sh /usr/local/bin/start-taskora
COPY --from=build /app /app

# What is the same on every server. Railway's variables add the secrets,
# and win over these.
ENV APP_NAME=Taskora \
    APP_ENV=production \
    APP_DEBUG=false \
    APP_LOCALE=ar \
    APP_FALLBACK_LOCALE=en \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=warning \
    DB_CONNECTION=mysql \
    SESSION_DRIVER=database \
    SESSION_ENCRYPT=true \
    SESSION_SECURE_COOKIE=true \
    CACHE_STORE=database \
    QUEUE_CONNECTION=database \
    TRUSTED_PROXIES=* \
    BROADCAST_CONNECTION=reverb \
    REVERB_APP_ID=taskora \
    REVERB_APP_KEY=taskora \
    REVERB_PORT=443 \
    REVERB_SCHEME=https \
    MAIL_MAILER=log \
    TASKORA_FILES_DISK=local \
    TASKORA_BACKUP_ENABLED=false \
    TASKORA_API_DOCS=false \
    PORT=8080

EXPOSE 8080

CMD ["start-taskora"]
