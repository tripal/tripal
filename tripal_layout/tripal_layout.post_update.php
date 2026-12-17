<?php

/**
 * @file
 * Post-update functions for Tripal Layout.
 *
 * Post update hooks must remain procedural.
 */

declare(strict_types=1);

use Drupal\Core\Config\Entity\ConfigEntityUpdater;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;

/**
 * Updates tripal_layout default views to use tripal_field_group_table.
 */
function tripal_layout_post_update_12001(): string {
  // The functionality of the Field Group Table module is being migrated
  // into this module (Tripal Layout). The formatter is renamed from
  // field_group_table to tripal_field_group_table to prevent potential
  // conflicts. Display updates have to be run in a post_update hook.
  $all_config_names = \Drupal::configFactory()->listAll();

  $count = 0;
  foreach ($all_config_names as $config_name) {
    $config = \Drupal::configFactory()->getEditable($config_name);
    $changed = FALSE;
    $layouts = $config->get('layouts') ?? [];
    foreach ($layouts as $layout_key => $layout) {
      if (!empty($layout['field_groups'])) {
        foreach ($layout['field_groups'] as $group_key => $group) {
          if (($group['type'] ?? NULL) === 'field_group_table') {
            $layouts[$layout_key]['field_groups'][$group_key]['type'] =
              'tripal_field_group_table';
            $changed = TRUE;
            $count++;
          }
        }
      }
    }

    if ($changed) {
      $config->set('layouts', $layouts)->save();
    }
  }

  return (string) t('Updated @count Tripal layout default view field groups.', [
    '@count' => $count,
  ]);
}

/**
 * Updates entity view displays to use tripal_field_group_table.
 */
function tripal_layout_post_update_12002(array &$sandbox = []): string {
  $sandbox['count'] ??= 0;

  \Drupal::classResolver(ConfigEntityUpdater::class)->update($sandbox, 'entity_view_display', function (EntityViewDisplayInterface $display) use (&$sandbox): bool {
    $groups = $display->getThirdPartySettings('field_group');
    $changed = FALSE;

    foreach ($groups as $group_name => $group) {
      if (($group['format_type'] ?? NULL) === 'field_group_table') {
        $group['format_type'] = 'tripal_field_group_table';
        $display->setThirdPartySetting('field_group', $group_name, $group);
        $changed = TRUE;
        $sandbox['count']++;
      }
    }

    return $changed;
  });

  return (string) t('Updated @count entity view display field groups.', [
    '@count' => $sandbox['count'],
  ]);
}

/**
 * Uninstalls the field_group_table module.
 */
function tripal_layout_post_update_12003(): string {
  if (\Drupal::moduleHandler()->moduleExists('field_group_table')) {
    \Drupal::service('module_installer')->uninstall(['field_group_table']);
    return (string) t('Uninstalled the Field Group Table module.');
  }
  else {
    return (string) t('Field Group Table module was already uninstalled.');
  }
}
