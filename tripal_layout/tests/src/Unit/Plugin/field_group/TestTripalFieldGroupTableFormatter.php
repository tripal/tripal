<?php

namespace Drupal\Tests\tripal_layout\Unit\Plugin\field_group;

use Drupal\tripal_layout\Plugin\field_group\FieldGroupFormatter\TripalFieldGroupTableFormatter;

/**
 * Helper class for the TripalFieldGroupTableFormatter tests
 */
class TestTripalFieldGroupTableFormatter extends TripalFieldGroupTableFormatter {

  public function callGetTableCssClasses(array $element) {
    return $this->getTableCssClasses($element);
  }

  public function callBuildRow(array $element, $field_name) {
    return $this->buildRow($element, $field_name);
  }

  public function callGetRowItem(array $element, $field_name) {
    return $this->getRowItem($element, $field_name);
  }

  public function callBuildRowView(array $element) {
    return $this->buildRowView($element);
  }

  public function callBuildRowForm(array $element) {
    return $this->buildRowForm($element);
  }

  public function callGetTableHeader() {
    return $this->getTableHeader();
  }

  public function callBuildAdditionalContent($type) {
    return $this->buildAdditionalContent($type);
  }

  public function callGetElementTitleData(array $element) {
    return $this->getElementTitleData($element);
  }

  public function callHideElementTitle(array &$element) {
    $this->hideElementTitle($element);
  }

}
