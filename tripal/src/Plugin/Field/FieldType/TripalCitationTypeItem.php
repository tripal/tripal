<?php

namespace Drupal\tripal\Plugin\Field\FieldType;

use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tripal\TripalField\Attribute\TripalFieldType;
use Drupal\tripal\TripalField\TripalFieldItemBase;
use Drupal\tripal\TripalStorage\VarCharStoragePropertyType;

/**
 * Plugin implementation of the 'Tripal Citation Field Type' field type.
 */
#[TripalFieldType(
  id: 'tripal_citation_type',
  category: 'tripal',
  label: new TranslatableMarkup('Tripal Citation Field Type'),
  description: new TranslatableMarkup('Add a citable publication to a content type.'),
  default_widget: 'default_tripal_citation_type_widget',
  default_formatter: 'default_tripal_citation_type_formatter',
  cardinality: 1,
)]
class TripalCitationTypeItem extends TripalFieldItemBase {

  /**
   * The unique identifier of this field.
   *
   * NOTE: must match the id in the Attribute.
   *
   * @var string
   */
  public static string $id = "tripal_citation_type";

  /**
   * {@inheritdoc}
   */
  public static function defaultFieldSettings(): array {
    $settings = [];
    return $settings + parent::defaultFieldSettings();
  }

  /**
   * {@inheritdoc}
   */
  public static function defaultStorageSettings(): array {
    $settings = [
      'storage_plugin_id' => 'drupal_sql_storage',
    ];
    return $settings + parent::defaultStorageSettings();
  }

  /**
   * {@inheritdoc}
   */
  public static function generateSampleValue(FieldDefinitionInterface $field_definition): array {
    $value = [];

    $value['record_id'] = 0;
    $value['value'] = '';

    return [$value];
  }

  /**
   * {@inheritdoc}
   */
  public static function tripalTypes($field_definition): array {

    // Use the field settings to extract the information we need to make
    // generic fields.
    $entity_type_id = $field_definition->getTargetEntityTypeId();
    $storage_settings = $field_definition->getSettings();
    $termIdSpace = $storage_settings['termIdSpace'];
    $termAccession = $storage_settings['termAccession'];

    // Use a default term if one is not set.
    $term = 'NCIT:C41196';
    if ($termIdSpace) {
      $term = $termIdSpace . ':' . $termAccession;
    }

    return [
      new VarCharStoragePropertyType($entity_type_id, self::$id, "value", $term),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getConstraints(): array {
    $constraints = parent::getConstraints();
    return $constraints;
  }

}
