<?php

namespace Drupal\tripal_chado\Plugin\Field\FieldType;

use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tripal\TripalField\Attribute\TripalFieldType;
use Drupal\tripal_chado\TripalField\ChadoFieldItemBase;
use Drupal\tripal_chado\TripalStorage\ChadoIntStoragePropertyType;
use Drupal\tripal_chado\TripalStorage\ChadoTextStoragePropertyType;
use Drupal\tripal_chado\TripalStorage\ChadoBpCharStoragePropertyType;
use Drupal\tripal\Entity\TripalEntityType;

/**
 * Plugin implementation of Default Tripal field for sequence data.
 */
#[TripalFieldType(
  id: 'chado_sequence_type_default',
  category: 'tripal_chado',
  label: new TranslatableMarkup('Chado Sequence Residues'),
  description: new TranslatableMarkup('Manages sequence residues for content types storing data in the chado feature table.'),
  default_widget: 'chado_sequence_widget_default',
  default_formatter: 'chado_sequence_formatter_default',
  cardinality: 1,
)]
class ChadoSequenceTypeDefault extends ChadoFieldItemBase {

  /**
   * The id for this field. Must match the attribute value.
   *
   * @var string
   */
  public static $id = "chado_sequence_type_default";

  /**
   * {@inheritdoc}
   */
  public static function mainPropertyName(): ?string {
    // The property that indicates if this field is empty.
    return 'residues';
  }

  /**
   * {@inheritdoc}
 *
 * @return string
 *   The name of the main display property.
 */
public static function mainDisplayPropertyName(): string {
    // The property to use in the entity title/url.
    return 'residues';
  }

  /**
   * {@inheritdoc}
 *
 * @return array
 *   The default field settings.
 */
public static function defaultFieldSettings(): array {
    $settings = parent::defaultFieldSettings();
    $settings['termIdSpace'] = 'data';
    $settings['termAccession'] = '2044';
    return $settings;
  }

  /**
   * {@inheritdoc}
   *
   * @return array
   *   The default field storage settings.
   */
  public static function defaultStorageSettings(): array {
    $settings = parent::defaultStorageSettings();
    $settings['storage_plugin_settings']['base_table'] = 'feature';

    return $settings;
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
    $value['residues'] = 'ACCCGCATTCCGGCGCTG';
    $value['seqlen'] = 18;
    $value['md5checksum'] = md5('ACCCGCATTCCGGCGCTG');

    return [$value];
  }

  /**
   * {@inheritdoc}
   */
  public static function tripalTypes($field_definition): array {
    $entity_type_id = $field_definition->getTargetEntityTypeId();

    // Get the property terms by using the Chado table columns they map to.
    $residues_term = self::getColumnTermId('feature', 'residues', 'data:2044');
    $seqlen_term = self::getColumnTermId('feature', 'seqlen', 'data:1249');
    $md5checksum_term = self::getColumnTermId('feature', 'md5checksum', 'data:2190');

    // Return the properties for this field.
    $properties = [];
    $properties[] = new ChadoIntStoragePropertyType($entity_type_id, self::$id, 'record_id', self::$record_id_term, [
      'action' => 'store_id',
      'drupal_store' => TRUE,
      'path' => 'feature.feature_id',
    ]);
    $properties[] = new ChadoTextStoragePropertyType($entity_type_id, self::$id, 'residues', $residues_term, [
      'action' => 'store',
      'path' => 'feature.residues',
    ]);

    $properties[] = new ChadoIntStoragePropertyType($entity_type_id, self::$id, 'seqlen', $seqlen_term, [
      'action' => 'store',
      'path' => 'feature.seqlen',
    ]);

    // Hard-coded as the length of MD5Checksum supported by the
    // chado feature.md5checksum column.
    $md5checksum_len = 32;
    $properties[] = new ChadoBpCharStoragePropertyType($entity_type_id, self::$id, 'md5checksum', $md5checksum_term, $md5checksum_len, [
      'action' => 'store',
      'path' => 'feature.md5checksum',
    ]);

    return $properties;
  }

  /**
   * {@inheritDoc}
   *
   * @see \Drupal\tripal_chado\TripalField\ChadoFieldItemBase::isCompatible()
   */
  public function isCompatible(TripalEntityType $entity_type) : bool {
    $compatible = FALSE;

    // Get the base table for the content type.
    $base_table = $entity_type->getThirdPartySetting('tripal', 'chado_base_table');
    // This is a "specialty" field for a single content type.
    if ($base_table == 'feature') {
      $compatible = TRUE;
    }
    return $compatible;
  }

  /**
   * {@inheritDoc}
   *
   * @see \Drupal\tripal\TripalField\Interfaces\TripalFieldItemInterface::discover()
   */
  public static function discover(
    TripalEntityType $bundle,
    string $field_id,
    array $field_types,
    array $field_instances,
    array $options = [],
  ): array {

    // Specific settings for this field.
    $options += [
      'id' => self::$id,
      'base_table' => 'feature',
      'base_column' => 'residues',
      'label' => 'Sequence Residues',
      'termIdSpace' => 'data',
      'termAccession' => '2044',
      'description' => 'One or more molecular sequences, possibly with associated annotation.',
    ];

    // Call the parent discover() with this field's specific options.
    $field_list = parent::discover($bundle, $field_id, $field_types, $field_instances, $options);
    return $field_list;
  }

}
