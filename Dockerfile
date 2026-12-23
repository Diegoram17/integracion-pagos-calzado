# Servidor de la tienda: PHP 8.2 con Apache
FROM php:8.2-apache

# Extensión para conectarse a MySQL y ajustes de PHP para producción.
# expose_php = Off evita anunciar la versión de PHP
RUN docker-php-ext-install mysqli \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && echo "expose_php = Off" > "$PHP_INI_DIR/conf.d/tienda.ini"

# CI_ENV=production oculta los errores. PORT es el puerto donde escucha Apache;
# el servicio de internet puede cambiarlo
ENV CI_ENV=production PORT=80
RUN sed -i 's/Listen 80/Listen ${PORT}/' /etc/apache2/ports.conf \
    && sed -i 's/:80>/:${PORT}>/' /etc/apache2/sites-available/000-default.conf

# Cabeceras de seguridad (.htaccess). Las visitas a un pedido no se registran,
# porque su dirección lleva el token secreto
RUN a2enmod -q headers \
    && sed -i 's/access.log combined/access.log combined env=!privado/' /etc/apache2/sites-available/000-default.conf \
    && echo 'SetEnvIfNoCase Request_URI "/pedido/(ver|estado)" privado' > /etc/apache2/conf-enabled/privado.conf

COPY . /var/www/html/

# Las plantillas leen variables de entorno: aquí no se escribe ninguna clave.
# Apache solo puede escribir en las carpetas de caché y registros
RUN cp application/config/database.example.php application/config/database.php \
    && cp application/config/pagos.example.php application/config/pagos.php \
    && chown -R www-data:www-data application/cache application/logs
