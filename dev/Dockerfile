# Local preview only. Mirrors shared hosting: Apache with PHP, SQLite and GD (plus pdo_pgsql for the Vercel test).
FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libwebp-dev libjpeg62-turbo-dev libpng-dev libpq-dev \
 && docker-php-ext-configure gd --with-webp --with-jpeg && docker-php-ext-install gd pdo_pgsql \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite headers \
 && sed -i 's#/var/www/html#/site/public#g' /etc/apache2/sites-available/000-default.conf \
 && printf '<Directory /site/public>\n  AllowOverride All\n  Require all granted\n</Directory>\n' > /etc/apache2/conf-enabled/site.conf \
 && sed -i 's/Listen 80$/Listen 8080/' /etc/apache2/ports.conf && sed -i 's/\*:80>/*:8080>/' /etc/apache2/sites-available/000-default.conf \
 && chmod -R a+rwX /var/run/apache2 /var/lock/apache2 /var/log/apache2 \
 && printf 'upload_max_filesize=16M\npost_max_size=40M\n' > /usr/local/etc/php/conf.d/site.ini
