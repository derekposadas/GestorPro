FROM php:8.3-apache

# Extensión de MySQL para PDO y módulo de cabeceras de Apache
RUN docker-php-ext-install pdo_mysql && a2enmod headers \
    && sed -ri 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

COPY index.html .htaccess /var/www/html/
COPY api/ /var/www/html/api/
# Datos de ejemplo para el modo demo (.htaccess impide descargarlos)
COPY database.sql /var/www/html/

# Render indica el puerto en la variable PORT; en local se usa el 80
CMD ["sh", "-c", "sed -ri \"s/^Listen [0-9]+/Listen ${PORT:-80}/\" /etc/apache2/ports.conf && sed -ri \"s/<VirtualHost \\*:[0-9]+>/<VirtualHost *:${PORT:-80}>/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
