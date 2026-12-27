ARG phpversion='8.5'
FROM php:${phpversion}-apache-bookworm

## PHP Version above is defined in the global scope.
# We need to redefine it here in the build stage scope to be able to use it in the RUN commands below.
# See https://docs.docker.com/engine/reference/builder/#understand-how-arg-and-from-interact
ARG phpversion

## Now define the args only needed within the build scope.
ARG drupalversion='11.4.x'
ARG postgresqlversion='18'
ARG chadoschema='chado'
ARG installchado=TRUE
ARG phpuploadsize=8M

# Label docker image
LABEL drupal.version=${drupalversion}
LABEL drupal.stability="production"
LABEL tripal.version="4.x-dev"
LABEL tripal.stability="development"
LABEL os.version="bookworm"
LABEL postgresql.version="${postgresqlversion}"

HEALTHCHECK --interval=2m --timeout=30s --start-period=2m --retries=3 CMD [ "pg_isready", "-U", "postgres" ]

COPY . /app
COPY tripaldocker/init_scripts/motd /etc/motd

## Install some basic support programs and update apt-get.
RUN chmod -R +x /app && apt-get update 1> ~/aptget.update.log \
  && apt-get install git unzip zip wget gnupg2 supervisor vim --yes -qq 1> ~/aptget.extras.log

## Php Installer for Extensions (PIE)
RUN wget -q https://github.com/php/pie/releases/latest/download/pie.phar \
  && chmod +x pie.phar \
  && mv pie.phar /usr/local/bin/pie

########## POSTGRESQL #########################################################

## See https://stackoverflow.com/questions/51033689/how-to-fix-error-on-postgres-install-ubuntu
RUN mkdir -p /usr/share/man/man1 && mkdir -p /usr/share/man/man7

## Add the PostgreSQL Package Source for versions > 15, default for debian 12 bookworm
RUN if dpkg --compare-versions "$postgresqlversion" gt 15; then \
  apt-get install -y curl apt-transport-https gpg --yes -qq 1>> ~/aptget.extras.log \
  && curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc | gpg --dearmor -o /usr/share/keyrings/postgresql-keyring.gpg \
  && echo "deb [signed-by=/usr/share/keyrings/postgresql-keyring.gpg] http://apt.postgresql.org/pub/repos/apt/ bookworm-pgdg main" > /etc/apt/sources.list.d/postgresql.list \
  && apt-get update 1>> ~/aptget.update.log ; \
  fi

## Install PostgreSQL version ${postgresqlversion}
RUN DEBIAN_FRONTEND=noninteractive apt-get update \
  && DEBIAN_FRONTEND=noninteractive apt-get install -y postgresql-${postgresqlversion} postgresql-client-${postgresqlversion} postgresql-contrib-${postgresqlversion}

## Run the rest of the commands as the ``postgres`` user
## created by the ``postgres-${postgresqlversion}`` package when it was installed.
USER postgres

## Create a PostgreSQL role named ``docker`` with ``docker`` as the password and
## then create a database `docker` owned by the ``docker`` role.
RUN /etc/init.d/postgresql start &&\
  psql --command "CREATE USER docker WITH SUPERUSER PASSWORD 'docker';"  \
  && createdb -O docker docker \
  && psql --command="CREATE USER drupaladmin WITH PASSWORD 'drupaldevelopmentonlylocal'" \
  && psql --command="ALTER USER drupaladmin WITH LOGIN" \
  && psql --command="ALTER USER drupaladmin WITH CREATEDB" \
  && psql --command="CREATE DATABASE sitedb WITH OWNER drupaladmin" \
  && psql sitedb --command="CREATE EXTENSION pg_trgm" \
  && service postgresql stop

## Now back to the root user.
USER root

## Adjust PostgreSQL configuration so that remote connections to the
## database are possible.
RUN mv /app/tripaldocker/default_files/postgresql/pg_hba.conf /etc/postgresql/${postgresqlversion}/main/pg_hba.conf

## And add ``listen_addresses`` to ``/etc/postgresql/${postgresqlversion}/main/postgresql.conf``
RUN echo "listen_addresses='*'" >> /etc/postgresql/${postgresqlversion}/main/postgresql.conf \
  && echo "max_locks_per_transaction = 1024" >> /etc/postgresql/${postgresqlversion}/main/postgresql.conf

########## PHP EXTENSIONS #####################################################
RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

## Xdebug
RUN pie install xdebug/xdebug \
  && docker-php-ext-enable xdebug \
  && cat /app/tripaldocker/default_files/xdebug/xdebug-coverage.ini >> /usr/local/etc/php/php.ini \
  && echo "error_reporting=E_ALL" >> /usr/local/etc/php/conf.d/error_reporting.ini \
  && cp /app/tripaldocker/default_files/xdebug/xdebug.ini /usr/local/etc/php/conf.d/docker-php-ext-xdebug.dis \
  && rm /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini

## install the PHP extensions we need.
## Opcache extension is bundled by default in PHP 8.5+.
RUN set -eux; \
  \
  if command -v a2enmod; then \
  a2enmod rewrite; \
  fi; \
  \
  opcache="opcache"; \
  if $(dpkg --compare-versions "${phpversion}" "ge" "8.5"); then opcache=""; fi; \
  \
  savedAptMark="$(apt-mark showmanual)"; \
  \
  apt-get update; \
  apt-get install -y --no-install-recommends \
  libfreetype6-dev \
  libjpeg-dev \
  libpng-dev \
  libwebp-dev \
  libpq-dev \
  libzip-dev \
  ; \
  \
  docker-php-ext-configure gd \
  --with-freetype \
  --with-jpeg=/usr \
  --with-webp \
  ; \
  \
  docker-php-ext-install -j "$(nproc)" \
  gd \
  $opcache \
  pdo_mysql \
  pdo_pgsql \
  pgsql \
  zip \
  ; \
  \
  # reset apt-mark's "manual" list so that "purge --auto-remove" will remove all build dependencies
  apt-mark auto '.*' > /dev/null; \
  apt-mark manual $savedAptMark; \
  ldd "$(php -r 'echo ini_get("extension_dir");')"/*.so \
  | awk '/=>/ { so = $(NF-1); if (index(so, "/usr/local/") == 1) { next }; gsub("^/(usr/)?", "", so); printf "*%s\n", so }' \
  | sort -u \
  | xargs -r dpkg-query -S \
  | cut -d: -f1 \
  | sort -u \
  | xargs -rt apt-mark manual; \
  \
  apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false; \
  rm -rf /var/lib/apt/lists/*

## set recommended PHP.ini settings
## see https://secure.php.net/manual/en/opcache.installation.php
RUN { \
  echo 'opcache.memory_consumption=128'; \
  echo 'opcache.interned_strings_buffer=8'; \
  echo 'opcache.max_accelerated_files=4000'; \
  echo 'opcache.revalidate_freq=60'; \
  echo 'opcache.fast_shutdown=1'; \
  echo 'opcache.memory_limit=1028M';\
  } > /usr/local/etc/php/conf.d/opcache-recommended.ini

RUN echo 'memory_limit = 1028M' >> /usr/local/etc/php/conf.d/docker-php-memlimit.ini \
  && sed -i 's/upload_max_filesize = 2M/upload_max_filesize = '"$phpuploadsize"'/' /usr/local/etc/php/php.ini

WORKDIR /var/www/html

############# APACHE ##########################################################

# Fix Could not determine server's fully qualified domain name.
RUN echo "ServerName localhost" >> /etc/apache2/apache2.conf

############# DRUPAL ##########################################################

## Environment variables used for phpunit testing.
ENV SIMPLETEST_BASE_URL=http://localhost
ENV SIMPLETEST_DB=pgsql://drupaladmin:drupaldevelopmentonlylocal@localhost/sitedb
ENV BROWSER_OUTPUT_DIRECTORY=/var/www/drupal/web/sites/default/files/simpletest
ENV COMPOSER_MEMORY_LIMIT=-1
ENV COMPOSER_NO_INTERACTION=1
ENV COMPOSER_ALLOW_SUPERUSER=1

## Install composer and Drush.
WORKDIR /var/www

RUN chmod a+x /app/tripaldocker/init_scripts/composer-init.sh \
  && /app/tripaldocker/init_scripts/composer-init.sh

## As of Drupal 11.5.0, Drupal core release packages will no longer include tests,
## including the core/tests/bootstrap.php file. For local development to install
## core from source, we need to do the following:
RUN case "$drupalversion" in \
    11.4*) \
      : ;; \
    *) \
      composer config --global preferred-install.drupal/core source ;; \
  esac \

## Use composer to install Drupal.
WORKDIR /var/www
ARG requiredcomposerpackages="drupal/core:${drupalversion} drupal/core-dev:${drupalversion} drush/drush phpspec/prophecy-phpunit drupal/field_group"
##     NOTE: gin (now named default_admin) is now the default admin theme in Drupal 12.
##           olvero has been moved out of drupal core.
##           gin_toolbar is deprecated.
ARG composerpackages="drupal/devel drupal/devel_php"
RUN composer create-project drupal/recommended-project:${drupalversion} --stability dev --no-install drupal \
  && cd drupal \
  && composer config --no-plugins allow-plugins.composer/installers true \
  && composer config --no-plugins allow-plugins.drupal/core-composer-scaffold true \
  && composer config --no-plugins allow-plugins.drupal/core-project-message true \
  && composer config --no-plugins allow-plugins.dealerdirect/phpcodesniffer-composer-installer true \
  && rm composer.lock \

  && case "$drupalversion" in \
    11.4*) \
      composerpackages="$composerpackages drupal/gin_toolbar drupal/gin" ;; \
    *) \
      composerpackages="$composerpackages drupal/olivero" ;; \
  esac \
  && packages="${requiredcomposerpackages} ${composerpackages}" \
  && composer require --dev $packages \
  && composer install

## Set files directory permissions
RUN mkdir /var/www/drupal/web/sites/default/files \
  && mkdir /var/www/drupal/web/sites/default/files/simpletest \
  && chown -R www-data:www-data /var/www/drupal \
  && chmod 02775 -R /var/www/drupal/web/sites/default/files \
  && usermod -g www-data root

## Install Drupal.
RUN cd /var/www/drupal \
  && service apache2 start \
  && service postgresql start \
  && for i in $(seq 1 30); do \
    if pg_isready -h localhost -p 5432 -q; then \
      break; \
    fi; \
    echo "Waiting for PostgreSQL..."; \
    sleep 1; \
  done \
  && pg_isready -h localhost -p 5432 \
  && echo "PostgreSQL is ready" \
  && php /app/tripaldocker/init_scripts/install-drupal.php \
  && service apache2 stop \
  && service postgresql stop

## Handle Admin theme
RUN case "$drupalversion" in \
  11.4*) \
    cd /var/www/drupal \
    && service apache2 start \
    && service postgresql start \
    && /var/www/drupal/vendor/drush/drush/drush theme:enable gin --yes \
    && /var/www/drupal/vendor/drush/drush/drush config-set system.theme admin gin --yes \
    && /var/www/drupal/vendor/drush/drush/drush config-set gin.settings enable_darkmode auto --yes \
    && /var/www/drupal/vendor/drush/drush/drush config-set gin.settings preset_accent_color neutral --yes \
    && /var/www/drupal/vendor/drush/drush/drush config-set gin.settings preset_focus_color dark --yes \
    && /var/www/drupal/vendor/drush/drush/drush config-set gin.settings classic_toolbar new --yes \
    && /var/www/drupal/vendor/drush/drush/drush config-set gin.settings secondary_toolbar_frontend 1 --yes \
    && /var/www/drupal/vendor/drush/drush/drush config-set gin.settings layout_density small --yes \
    && /var/www/drupal/vendor/drush/drush/drush config-set gin.settings show_user_theme_settings 1 --yes \
    && service apache2 stop \
    && service postgresql stop ;; \
  *) \
    : ;; \
esac

############# Scripts #########################################################

## Configuration files & Activation script, and done with /app
RUN mv /app/tripaldocker/init_scripts/supervisord.conf /etc/supervisord.conf \
  && mv /app/tripaldocker/default_files/000-default.conf /etc/apache2/sites-available/000-default.conf \
  && echo "\$settings['trusted_host_patterns'] = ['^localhost$', '^127\.0\.0\.1$']; \
     if (isset(\$_SERVER['SERVER_NAME'])) {\$settings['trusted_host_patterns'][] = \$_SERVER['SERVER_NAME'];}" >> /var/www/drupal/web/sites/default/settings.php \
  && mv /app/tripaldocker/init_scripts/init.sh /usr/bin/init.sh \
  && chmod +x /usr/bin/init.sh \
  && mv /app/tripaldocker/default_files/xdebug/xdebug_toggle.sh /usr/bin/xdebug_toggle.sh \
  && echo "\$config['system.logging']['error_level'] = 'verbose';" >> /var/www/drupal/web/sites/default/settings.php \
  && rm -rf /app

## Make global commands. Symlink for drupal9 is for backward compatibility.
## For Drupal 11.4, dr links to drush so contrib modules don't have to do
## a version test to know which command to use. Drupal 11.5+ has no drush.
RUN ln -s /var/www/drupal/vendor/phpunit/phpunit/phpunit /usr/local/bin/ \
  && ln -s /var/www/drupal /var/www/drupal9 \
  && case "$drupalversion" in \
    11.4*) \
      ln -s /var/www/drupal/vendor/bin/drush /usr/local/bin/ \
      && ln -s /var/www/drupal/vendor/bin/drush /usr/local/bin/dr ;; \
    *) \
      ln -s /var/www/drupal/vendor/bin/dr /usr/local/bin/ ;; \
  esac

## Set the working directory to DRUPAL_ROOT
WORKDIR /var/www/drupal/web

## Expose http, xdebug and psql port
EXPOSE 80 5432 9003

ENTRYPOINT ["init.sh"]
