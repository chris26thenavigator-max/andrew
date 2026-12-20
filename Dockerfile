FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_mysql pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . /var/www/html
RUN chown -R www-data:www-data /var/www/html

COPY docker-entrypoint.sh /usr/local/bin/crms-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/crms-entrypoint \
    && chmod +x /usr/local/bin/crms-entrypoint

EXPOSE 10000
CMD ["crms-entrypoint"]
