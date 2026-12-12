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

  /**
   * Returns a form to configure settings for the formatter.
   *
   * Invoked in field_group_field_ui_display_form_alter to allow
   * administrators to configure the formatter. The field_group module takes
   * care of handling submitted form values.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return array
   *   The form elements for the formatter settings.
   */
  public function callSettingsForm(array $form, FormStateInterface $form_state) {
    return $this->settingsForm($form, $form_state);
  }

  /**
   * Field formatter prerender function.
   *
   * Allows the field group formatter to manipulate the field group array and
   * attach the formatters rendering element.
   *
   * @param array $element
   *   The field group render array.
   * @param array $render_array
   *   The render array of the entity or form this group is being built within.
   */
  public function callPreRender(&$element, $render_array) {
    $this->preRender($element, $render_array);
  }

}
