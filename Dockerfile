FROM php:8.2-apache

RUN docker-php-ext-install pdo_mysql

WORKDIR /var/www/html
COPY . /var/www/html
RUN chown -R www-data:www-data /var/www/html

COPY docker-entrypoint.sh /usr/local/bin/crms-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/crms-entrypoint \
    && chmod +x /usr/local/bin/crms-entrypoint

EXPOSE 10000
CMD ["crms-entrypoint"]
