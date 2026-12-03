FROM php:8.3-apache

# Extensión de MySQL para PDO y módulo de cabeceras de Apache
RUN docker-php-ext-install pdo_mysql && a2enmod headers \
    && sed -ri 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

COPY index.html .htaccess /var/www/html/
COPY api/ /var/www/html/api/
