<?php

namespace Drupal\Tests\tripal_layout\Unit\Plugin\field_group;

use Drupal\tripal_layout\Plugin\field_group\FieldGroupFormatter\TripalFieldGroupTableFormatter;

/**
 * Helper class for the TripalFieldGroupTableFormatter tests.
 */
class TestTripalFieldGroupTableFormatter extends TripalFieldGroupTableFormatter {

  /**
   * Return table CSS classes list.
   *
   * @param array $element
   *   Rendering array of an element.
   *
   * @return array
   *   Table CSS classes list.
   */
  public function callGetTableCssClasses(array $element) {
    return $this->getTableCssClasses($element);
  }

  /**
   * Build table row for requested element.
   *
   * @param array $element
   *   Rendering array of an element.
   * @param string $field_name
   *   The name of currently handling field.
   *
   * @return array
   *   Table row definition on success or an empty array otherwise.
   */
  public function callBuildRow(array $element, $field_name) {
    return $this->buildRow($element, $field_name);
  }

  /**
   * Return item definition array.
   *
   * @param array $element
   *   Rendering array.
   * @param string $field_name
   *   Item field machine name.
   *
   * @return array
   *   Item definition array on success or empty array otherwise.
   */
  public function callGetRowItem(array $element, $field_name) {
    return $this->getRowItem($element, $field_name);
  }

  /**
   * Build table row for a "view" context.
   *
   * @param array $element
   *   Rendering array of an element.
   *
   * @return array
   *   Table row for a "view" context.
   */
  public function callBuildRowView(array $element) {
    return $this->buildRowView($element);
  }

  /**
   * Build table row for a "form" context.
   *
   * @param array $element
   *   Rendering array of an element.
   *
   * @return array
   *   Table row for a "form" context.
   */
  public function callBuildRowForm(array $element) {
    return $this->buildRowForm($element);
  }

  /**
   * Return table header.
   *
   * @return array
   *   Table header.
   */
  public function callGetTableHeader() {
    return $this->getTableHeader();
  }

  /**
   * Build header content (before table).
   *
   * @param string $type
   *   Type of additional content.
   *
   * @return array
   *   Table header content.
   */
  public function callBuildAdditionalContent($type) {
    return $this->buildAdditionalContent($type);
  }

  /**
   * Return title of a requested element.
   *
   * @param array $element
   *   Element definition.
   * @param int $lvl
   *   Current depth.
   *
   * @return array
   *   Title and Required status of a requested element.
   */
  public function callGetElementTitleData(array $element, $lvl = 0) {
    return $this->getElementTitleData($element, $lvl);
  }

  /**
   * Hide title of a requested element.
   *
   * @param array $element
   *   Element definition.
   * @param int $lvl
   *   Current depth.
   */
  public function callHideElementTitle(array &$element, $lvl = 0) {
    $this->hideElementTitle($element, $lvl);
  }

}
