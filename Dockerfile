FROM php:8.2-apache

# Force single MPM (prefork required for mod_php) and enable rewrite + headers
RUN rm -f /etc/apache2/mods-enabled/mpm_event.load \
    && rm -f /etc/apache2/mods-enabled/mpm_worker.load \
    && rm -f /etc/apache2/mods-enabled/mpm_event.conf \
    && rm -f /etc/apache2/mods-enabled/mpm_worker.conf \
    && a2enmod mpm_prefork rewrite headers

# Install PHP extensions & TLS root certificates required by Tanzeem (MySQL PDO/mysqli + GD + ZIP)
RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libzip-dev \
    zip \
    unzip \
    && update-ca-certificates \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) pdo pdo_mysql mysqli gd zip \
    && rm -rf /var/lib/apt/lists/*

# Ensure PHP upload/execution limits & clean session directory
RUN { \
    echo "upload_max_filesize=20M"; \
    echo "post_max_size=25M"; \
    echo "memory_limit=256M"; \
    echo "session.gc_maxlifetime=86400"; \
    } > /usr/local/etc/php/conf.d/tanzeem.ini

WORKDIR /var/www/html

COPY . /var/www/html/

RUN chown -R www-data:www-data /var/www/html \
    && printf '#!/bin/sh\nset -e\nPORT="${PORT:-80}"\nsed -ri "s/Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf\nsed -ri "s/<VirtualHost \\*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf\nexec apache2-foreground\n' > /usr/local/bin/docker-entrypoint-tanzeem.sh \
    && chmod +x /usr/local/bin/docker-entrypoint-tanzeem.sh

EXPOSE 80

CMD ["/usr/local/bin/docker-entrypoint-tanzeem.sh"]
