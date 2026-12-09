FROM php:8.3-apache
RUN apt-get update && apt-get install -y libpq-dev libcurl4-openssl-dev unzip git \
    && docker-php-ext-install pdo_pgsql pgsql curl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html/scenium
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --optimize-autoloader --ignore-platform-reqs
COPY . /var/www/html/scenium/
RUN printf '<?php header("Location: /scenium/index.php", true, 302);\n' > /var/www/html/index.php \
    && rm -f /var/www/html/scenium/supabase-test.php /var/www/html/scenium/supabase-login-test.php \
    && rm -rf /var/www/html/scenium/supabase-preview /var/www/html/scenium/config-mysql-backup.php \
    && chown -R www-data:www-data /var/www/html
EXPOSE 80
