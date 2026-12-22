<?php

namespace Drupal\tripal\Plugin\Field\FieldType;

use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tripal\TripalField\Attribute\TripalFieldType;
use Drupal\tripal\TripalField\TripalFieldItemBase;
use Drupal\tripal\TripalStorage\IntStoragePropertyType;

/**
 * Plugin implementation of the 'integer' field type.
 */
#[TripalFieldType(
  id: 'tripal_integer_type',
  category: 'tripal',
  label: new TranslatableMarkup('Tripal Integer Field Type'),
  description: new TranslatableMarkup('An integer field.'),
  default_widget: 'default_tripal_integer_type_widget',
  default_formatter: 'default_tripal_integer_type_formatter',
)]
class TripalIntegerTypeItem extends TripalFieldItemBase {

  /**
   * The id for this field. Must match the attribute value.
   *
   * @var string
   */
  public static $id = "tripal_integer_type";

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

    $value['record_id'] = 0;
    $value['value'] = mt_rand(1, 100000);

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
      new IntStoragePropertyType($entity_type_id, self::$id, "value", $term, [], 'tripal_default_id_space'),
    ];
  }

}
