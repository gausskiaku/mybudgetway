# MyBudgetWay — image for running the app yourself (see README, "Docker").
# Build:  docker compose build      Run:  docker compose up -d

# 1. PHP dependencies
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs

# 2. Interface (CSS, JS, fonts). Livewire's script comes from vendor/.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --from=vendor /app/vendor ./vendor
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# 3. The app: Ubuntu 24.04 LTS, PHP 8.3 + Apache
FROM ubuntu:24.04

ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
 && apt-get install -y --no-install-recommends ca-certificates apache2 libapache2-mod-php8.3 \
      php8.3-cli php8.3-mysql php8.3-intl php8.3-bcmath php8.3-gd php8.3-zip php8.3-mbstring \
      php8.3-xml php8.3-curl php8.3-opcache \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite headers deflate \
 && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
 && printf 'ServerName localhost\nServerTokens Prod\nServerSignature Off\n<Directory /var/www/html/public>\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/mybudgetway.conf \
 && a2enconf mybudgetway \
 && ln -sf /dev/stdout /var/log/apache2/access.log && ln -sf /dev/stderr /var/log/apache2/error.log \
 && printf 'upload_max_filesize=20M\npost_max_size=25M\nmemory_limit=256M\nexpose_php=Off\nvariables_order=EGPCS\n' \
      | tee /etc/php/8.3/apache2/conf.d/99-mybudgetway.ini > /etc/php/8.3/cli/conf.d/99-mybudgetway.ini \
 && rm -rf /var/www/html

WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build
COPY --from=vendor /usr/bin/composer /usr/local/bin/composer
RUN rm -f .env bootstrap/cache/*.php \
 && composer dump-autoload --optimize --no-dev --no-scripts --no-interaction \
 && php artisan package:discover --ansi \
 && chown -R www-data:www-data storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/mybudgetway-entrypoint
RUN chmod +x /usr/local/bin/mybudgetway-entrypoint

ENTRYPOINT ["mybudgetway-entrypoint"]
EXPOSE 80
CMD ["apachectl", "-D", "FOREGROUND"]
