# Kemet API - PHP 8.4 with Apache.
# Chosen because free hosting runs it as-is: one small image, no build step to pay for.
FROM php:8.4-apache

# pdo_pgsql is the only database driver the app needs; zip/gd are for file uploads and images.
RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev libzip-dev libonig-dev unzip \
 && docker-php-ext-install pdo_pgsql pdo mbstring zip opcache \
 && apt-get clean && rm -rf /var/lib/apt/lists/*

# Serve the app from public/ and send every request that is not a real file to index.php.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
 && sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf \
 && a2enmod rewrite headers

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader
COPY . .
RUN composer dump-autoload --optimize \
 && chown -R www-data:www-data storage bootstrap/cache

# The port free hosts give us is in $PORT; Apache listens on it at start.
COPY docker/start.sh /usr/local/bin/start.sh
RUN chmod +x /usr/local/bin/start.sh
EXPOSE 8080
CMD ["/usr/local/bin/start.sh"]
