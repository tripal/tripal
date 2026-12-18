<?php

namespace Drupal\tripal_layout\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for the Tripal Layout module.
 */
class TripalLayoutHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match): string|array|null {
    switch ($route_name) {
      // Main module help for the tripal_layout module.
      case 'help.page.tripal_layout':
        $output = '<h3>' . $this->t('About') . '</h3>';
        $output .= '<p>' . $this->t('Layouts for Tripal entity types.') . '</p>';
        return ['#markup' => $output];
    }
    return NULL;
  }

  /**
   * Implements hook_page_attachments().
   */
  #[Hook('page_attachments')]
  public function addPageAttachments(array &$attachments): void {
    $attachments['#attached']['library'][] = 'tripal_layout/tripal-layout';
  }

  /**
   * Implements hook_rebuild().
   */
  #[Hook('rebuild')]
  public function rebuild(): string {
    \Drupal::service('tripal_layout.rebuild_service')->executeRebuild();
    // Return value is only used for phpunit tests.
    return 'tripal_layout';
  }

  /**
   * This hook allows modules to alter rows, useful to remove empty rows.
   *
   * When removing rows, you must unset the corresponding key/value pairs
   * in both $element and $children.
   *
   * @param array &$element
   *   An array containing render API code for the field group.
   * @param array &$children
   *   An array with the keys of the render API children of $element as
   *   returned by element_children.
   *
   * @see element_children()
   */
  #[Hook('tripal_field_group_table_rows_alter')]
  public function tripalFieldGroupTableRowsAlter(array &$element, array &$children) {
    // Only operate on "view" mode.
    if ($element['#mode'] != 'view') {
      return;
    }

    // Properties whose presence determines that an element is not empty.
    $render_api_properties = ['#theme', '#markup', '#prefix', '#suffix', '#text', '#url'];

    foreach ($children as $index => $child) {
      // A row with a multi-value field is empty when the first element contains
      // no render API code.
      if (isset($element[$child][0]) && !array_intersect($render_api_properties, array_keys($element[$child][0]))) {
        unset($children[$index]);
        unset($element[$child]);
      }
    }
  }

}
