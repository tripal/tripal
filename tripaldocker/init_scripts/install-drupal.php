<?php

/**
 * @file
 * Installs Drupal with the Tripal project configuration.
 *
 * This replaces the Dockerfile install that we used prior to Drupal 12,
 * shown here for historical reasons, as this drush command no longer exists
 * in Drupal 12:
 * /var/www/drupal/vendor/drush/drush/drush site-install standard \
 * --db-url=pgsql://drupaladmin:drupaldevelopmentonlylocal@localhost/sitedb \
 * --account-mail="drupaladmin@local.dev" \
 * --account-name=drupaladmin \
 * --account-pass=some_admin_password \
 * --site-mail="drupaladmin@local.dev" \
 * --site-name="Tripal 4.x-dev on Drupal ${drupalversion}"
 */

use Drupal\Core\Config\FileStorage;
use Drupal\Core\Database\Database;
use Drupal\Core\Site\Settings;

chdir('web');
$class_loader = require '../vendor/autoload.php';

// Register the PostgreSQL database driver.
$class_loader->addPsr4(
  'Drupal\\pgsql\\',
  'core/modules/pgsql/src'
);

require_once 'core/includes/install.core.inc';
// This require is just to get the Drupal version.
require_once 'core/lib/Drupal.php';

$db_url = 'pgsql://drupaladmin:drupaldevelopmentonlylocal@localhost/sitedb';
$database = Database::convertDbUrlToConnectionInfo($db_url, FALSE);

$settings = [
  'parameters' => [
    'profile' => 'standard',
    'langcode' => 'en',
    'existing_config' => FALSE,
  ],
  'forms' => [
    'install_configure_form' => [
      'site_name' => 'Tripal 4.x-dev on Drupal ' . \Drupal::VERSION,
      'site_mail' => 'drupaladmin@local.dev',
      'account' => [
        'name' => 'drupaladmin',
        'mail' => 'drupaladmin@local.dev',
        'pass' => [
          'pass1' => 'some_admin_password',
          'pass2' => 'some_admin_password',
        ],
      ],
    ],
    'install_settings_form' => [
      'driver' => $database['namespace'],
      $database['namespace'] => $database,
    ],
  ],
];

// We expect this copy to always be executed.
if (!is_file('sites/default/settings.php')) {
  copy('sites/default/default.settings.php', 'sites/default/settings.php');
}

// Here is where we install drupal.
install_drupal($class_loader, $settings);

echo "Installed Drupal with the {$settings['parameters']['profile']} profile.\n";
