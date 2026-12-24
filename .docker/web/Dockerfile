FROM php:8.5-apache

# update
RUN apt update

# SW needed
RUN apt install make -y --fix-missing
RUN apt install ccache apt-utils -y --fix-missing

# the compiler of the base image (gcc, make, phpize) runs through ccache: the compiled extensions (gd, pecl redis, pcov) are cached
ENV PATH="/usr/lib/ccache:${PATH}"

# GD
RUN apt install zlib1g-dev libpng-dev libavif-dev libwebp-dev libjpeg-dev libxpm-dev libfreetype6-dev -y --fix-missing
RUN docker-php-ext-configure gd --enable-gd --with-jpeg --with-freetype --with-webp --with-avif --with-xpm
RUN docker-php-ext-install -j "$(nproc)" gd

# PDO
RUN apt install libpq-dev -y --fix-missing
RUN docker-php-ext-install -j "$(nproc)" pdo
RUN docker-php-ext-install -j "$(nproc)" pdo_pgsql

# Redis: the native RedisStorage of nette/caching 4 (the cache; sessions stay on Predis through contributte/redis)
RUN pecl install redis && docker-php-ext-enable redis

# ZIP (needed by composer packages of the test tooling, php-webdriver)
RUN apt install -y libzip-dev
RUN docker-php-ext-install zip

# Opcache: part of PHP itself since 8.5 (nothing to build), configured by opcache.ini below

# google
RUN docker-php-ext-install -j "$(nproc)" bcmath

# OpenSSL: part of PHP in the base image (php -m), only the headers for the extensions compiled below
RUN apt install libssl-dev -y --fix-missing

# search by ascii
RUN apt install libicu-dev -y --fix-missing
RUN docker-php-ext-install -j "$(nproc)" intl

# code coverage (`make coverage` / `composer coverage`): pcov, ONLY in this dev image (never in prod.Dockerfile) and switched
# off (pcov.enabled=0), so normal runs are as fast as without it; the coverage run turns it on with `php -d pcov.enabled=1`
RUN pecl install pcov && docker-php-ext-enable pcov
RUN echo "pcov.enabled=0" > /usr/local/etc/php/conf.d/docker-php-ext-pcov-off.ini

# OPcache: the same opcache.ini as alfred and family-tree, dev and production
COPY ./.docker/web/config/opcache.ini /usr/local/etc/php/conf.d/zzz-opcache-custom.ini

# mod rewrite
RUN a2enmod rewrite

# set ServerName and prevent some warning
RUN echo "ServerName web-project-web" >> /etc/apache2/apache2.conf

# the web root is www/: nothing else of the project has a URL (tests/Unit/DocumentRootIsWwwCest)
RUN sed -i 's|DocumentRoot /var/www/html$|DocumentRoot /var/www/html/www|' /etc/apache2/sites-available/000-default.conf \
    && grep -q 'DocumentRoot /var/www/html/www$' /etc/apache2/sites-available/000-default.conf

# no version of Apache in the headers and on its error pages
COPY ./.docker/web/config/apache-hide-version.conf /etc/apache2/conf-available/zz-hide-version.conf
RUN a2enconf zz-hide-version

# the token of an e-mail link is not written to the logs: a request that carries one is logged without its query string
COPY ./.docker/web/config/apache-secrets-out-of-logs.conf /etc/apache2/conf-available/zz-secrets-out-of-logs.conf
RUN a2enconf zz-secrets-out-of-logs
RUN sed -i 's|^\(\s*\)CustomLog ${APACHE_LOG_DIR}/access.log combined$|\1CustomLog ${APACHE_LOG_DIR}/access.log combined env=!secret_in_log\n\1CustomLog ${APACHE_LOG_DIR}/access.log without_query env=secret_in_log|' /etc/apache2/sites-available/000-default.conf \
    && grep -q 'without_query env=secret_in_log$' /etc/apache2/sites-available/000-default.conf

# Installation of Composer
RUN apt install git zip libzip-dev -y --fix-missing
COPY --from=composer /usr/bin/composer /usr/bin/composer

# Custom php.ini
COPY ./.docker/web/config/php.ini /usr/local/etc/php/

# install npm and node.js
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
COPY --from=node /usr/local/bin/node /usr/local/bin/node
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

# the files the containers write belong to the owner of the project: www-data takes its UID / GID at the start (dev-entrypoint); `as-dev`
# runs a command of `docker compose exec` (root) as www-data. Development only, prod.Dockerfile has none of it.
COPY ./.docker/web/dev/dev-entrypoint ./.docker/web/dev/as-dev /usr/local/bin/
RUN chmod 755 /usr/local/bin/dev-entrypoint /usr/local/bin/as-dev
RUN mkdir -p /home/www-data && chown www-data:www-data /home/www-data
ENTRYPOINT ["dev-entrypoint"]
# an ENTRYPOINT of its own forgets the CMD of the base image
CMD ["apache2-foreground"]

WORKDIR /var/www/html