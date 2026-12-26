ARG phpversion='8.4'
ARG drupalversion='11.4.x'
ARG postgresqlversion='18'
ARG buildplatform='linux/amd64'
FROM --platform=${buildplatform} tripalproject/tripaldocker-drupal:drupal${drupalversion}-php${phpversion}-pgsql${postgresqlversion}

## Redefine the global args so that they are within the build scope.
# See https://docs.docker.com/engine/reference/builder/#understand-how-arg-and-from-interact
ARG phpversion
ARG drupalversion
ARG postgresqlversion

## Now define the args only needed within the build scope.
ARG modules="devel,devel_php,field_group"
ARG tripalmodules='tripal,tripal_biodb,tripal_chado,tripal_layout,tripal_search_views'
ARG chadoschema='chado'
ARG installchado=TRUE
ARG migratechado=FALSE
# see issue #2000 for the reason for updating the PATH:
ENV PATH="/var/www/drupal/vendor/drush/drush:$PATH"

# Label docker image
LABEL tripal.version="4.x-dev"
LABEL tripal.stability="development"

HEALTHCHECK --interval=2m --timeout=30s --start-period=2m --retries=3 CMD [ "pg_isready", "-U", "postgres" ]

COPY . /tripal_app

############# Tripal ##########################################################

WORKDIR /var/www/drupal

RUN service apache2 start \
  && service postgresql start \
  && mkdir -p /var/www/drupal/web/modules/contrib \
  && cp -R /tripal_app /var/www/drupal/web/modules/contrib/tripal \
  && rm -rf /tripal_app \
  && allmodules="${tripalmodules},${modules}" \
  && case "$drupalversion" in \
    11.4*) \
      allmodules=$(echo "$allmodules" | tr ',' ' ') \
      && vendor/bin/drush en $allmodules -y ;; \
    *) \
      vendor/bin/dr en "$allmodules" --no-interaction ;; \
  esac \
  && cd web/modules/contrib/tripal \
  && rm phpunit.xml \
  && bash set_phpunit_config.sh \
  && service postgresql stop

# /usr/local/bin/dr links to drush for 11.4 in the drupal dockerfile image,
# or to dr for all later drupal versions.
RUN service apache2 start \
  && service postgresql start \
  && case "$drupalversion" in \
    11.4*) \
      drushcmd=vendor/bin/drush ;; \
    *) \
      drushcmd=vendor/bin/dr ;; \
  esac \
  && $drushcmd cache:rebuild \
  && if [ "$installchado" = "TRUE" ] && [ "$migratechado" = "TRUE" ]; then \
    $drushcmd trp-install-chado --schema-name=${chadoschema} \
    && $drushcmd trp-prep-chado --schema-name=${chadoschema} \
    && $drushcmd trp-migrate-chado --schema-name=${chadoschema}; \
  elif [ "$installchado" = "TRUE" ]; then \
    $drushcmd trp-install-chado --schema-name=${chadoschema} \
    && $drushcmd trp-prep-chado --schema-name=${chadoschema}; \
  fi \
  && service apache2 stop \
  && service postgresql stop

RUN service apache2 start \
  && service postgresql start \
  && if [ "$installchado" = "TRUE" ]; then \
    case "$drupalversion" in \
      11.4*) \
        vendor/bin/drush trp-import-types --collection_id=general_chado ;; \
      *) \
        vendor/bin/dr trp-import-types --collection_id=general_chado ;; \
    esac \
  fi \
  && curl https://qlty.sh | sh || true \
  && service apache2 stop \
  && service postgresql stop

# @todo Tripal devtools and olivero dark switch omitted on Drupal 12 until migrated.
RUN service postgresql start \
  && cd /var/www/drupal \
  && case "$drupalversion" in \
    11.4*) \
      vendor/bin/drush theme:enable olivero \
      && composer require tripal/tripal:4.x-dev tripal/tripal_devtools:4.x-dev drupal/olivero_dark_switch:1.0.x-dev --dev --with-all-dependencies \
      && vendor/bin/drush en tripal_devtools olivero_dark_switch --yes ;; \
    *) \
      vendor/bin/dr en olivero \
      && vendor/bin/dr config:set system.theme default olivero --no-interaction ;; \
  esac \
  && service postgresql stop
