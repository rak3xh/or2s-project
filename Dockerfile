FROM php:8.4-apache

RUN docker-php-ext-install -j"$(nproc)" mysqli \
    && a2enmod headers expires deflate \
    && a2dismod -f autoindex status

COPY docker/php.ini /usr/local/etc/php/conf.d/or2s.ini
COPY docker/ports.conf /etc/apache2/ports.conf
COPY docker/site.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /app
COPY . .

# Railway supplies PORT; 8080 is the default elsewhere.
ENV PORT=8080
EXPOSE 8080
USER www-data
