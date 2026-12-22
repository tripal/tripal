<?php

namespace Drupal\tripal\Plugin\Field\FieldType;

use Drupal\Component\Utility\Random;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tripal\TripalField\Attribute\TripalFieldType;
use Drupal\tripal\TripalField\TripalFieldItemBase;
use Drupal\tripal\TripalStorage\TextStoragePropertyType;

/**
 * Plugin implementation of the 'text' field type.
 */
#[TripalFieldType(
  id: 'tripal_text_type',
  category: 'tripal',
  label: new TranslatableMarkup('Tripal Text Field Type'),
  description: new TranslatableMarkup('A text field with no length limit.'),
  default_widget: 'default_tripal_text_type_widget',
  default_formatter: 'default_tripal_text_type_formatter',
)]
class TripalTextTypeItem extends TripalFieldItemBase {

  /**
   * The id for this field. Must match the attribute value.
   *
   * @var string
   */
  public static $id = "tripal_text_type";

  /**
   * {@inheritdoc}
 *
 * @return array
 *   The default field settings.
 */
public static function defaultFieldSettings(): array {
    $settings = [];
    return $settings + parent::defaultFieldSettings();
  }

  /**
   * {@inheritdoc}
   *
   * @return array
   *   The default field storage settings.
   */
  public static function defaultStorageSettings(): array {
    $settings = [
      'storage_plugin_id' => 'drupal_sql_storage',
    ];
    return $settings + parent::defaultStorageSettings();
  }

  /**
   * {@inheritdoc}
   *
   * @return array
   *   An array of sample field values.
   */
  public static function generateSampleValue(FieldDefinitionInterface $field_definition): array {
    $value = [];

    $random = new Random();
    $value['record_id'] = 0;
    $value['value'] = $random->sentences(9);

    return [$value];
  }

  /**
   * {@inheritdoc}
   */
  public static function tripalTypes($field_definition): array {
    $entity_type_id = $field_definition->getTargetEntityTypeId();
    $storage_settings = $field_definition->getSettings();
    $termIdSpace = $storage_settings['termIdSpace'];
    $termAccession = $storage_settings['termAccession'];

    // Use a default term if one is not set.
    $term = 'local:property';
    if ($termIdSpace) {
      $term = $termIdSpace . ':' . $termAccession;
    }

    return [
      new TextStoragePropertyType($entity_type_id, self::$id, "value", $term, [], 'tripal_default_id_space'),
    ];
  }

}
