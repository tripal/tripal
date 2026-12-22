<?php

namespace Drupal\tripal_chado\Plugin\Field\FieldType;

use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tripal\TripalField\Attribute\TripalFieldType;
use Drupal\tripal_chado\TripalField\ChadoFieldItemBase;
use Drupal\tripal_chado\TripalStorage\ChadoVarCharStoragePropertyType;
use Drupal\tripal_chado\TripalStorage\ChadoIntStoragePropertyType;
use Drupal\tripal_chado\TripalStorage\ChadoBoolStoragePropertyType;
use Drupal\tripal\Entity\TripalEntityType;
use Drupal\core\Form\FormStateInterface;

/**
 * Plugin implementation of Tripal synonym field type.
 */
#[TripalFieldType(
  id: 'chado_synonym_type_default',
  category: 'tripal_chado',
  label: new TranslatableMarkup('Chado Synonym'),
  description: new TranslatableMarkup('A chado syonym'),
  default_widget: 'chado_synonym_widget_default',
  default_formatter: 'chado_synonym_formatter_default',
)]
class ChadoSynonymTypeDefault extends ChadoFieldItemBase {

  /**
   * The id for this field. Must match the attribute value.
   *
   * @var string
   */
  public static $id = "chado_synonym_type_default";

  /**
   * {@inheritdoc}
   */
  public static function mainPropertyName(): ?string {
    // The property that indicates if this field is empty.
    return 'linker_synonym_fkey_id';
  }

  /**
   * {@inheritdoc}
 *
 * @return string
 *   The name of the main display property.
 */
public static function mainDisplayPropertyName(): string {
    // The property to use in the entity title/url.
    return 'name';
  }

  /**
   * {@inheritdoc}
   *
   * @return array
   *   The default field storage settings.
   */
  public static function defaultStorageSettings(): array {
    $settings = parent::defaultStorageSettings();
    $settings['storage_plugin_settings']['linker_table'] = '';
    $settings['storage_plugin_settings']['linker_fkey_column'] = '';
    return $settings;
  }

  /**
   * {@inheritdoc}
   */
  public static function defaultFieldSettings(): array {
    $settings = parent::defaultFieldSettings();
    $settings['termIdSpace'] = 'schema';
    $settings['termAccession'] = 'alternateName';
    return $settings;
  }

  /**
   * {@inheritdoc}
   */
  public function storageSettingsForm(array &$form, FormStateInterface $form_state, $has_data) {
    $elements = parent::storageSettingsForm($form, $form_state, $has_data);
    $elements['storage_plugin_settings']['base_table']['#element_validate'] = [
      [static::class, 'storageSettingsFormValidate'],
    ];
    return $elements;
  }

  /**
   * Form element validation handler.
   *
   * @param array $form
   *   The form where the settings form is being included in.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state of the (entire) configuration form.
   */
  public static function storageSettingsFormValidate(array $form, FormStateInterface $form_state) {
    // For Drupal ≥10.2 our values are now in the subform.
    $drupal_10_2 = $form_state->getValue(['field_storage']);
    if ($drupal_10_2) {
      $settings = $form_state->getValue(['field_storage', 'subform', 'settings']);
    }
    else {
      $settings = $form_state->getValue(['settings']);
    }
    if (!array_key_exists('storage_plugin_settings', $settings)) {
      return;
    }

    // Check if a corresponding synonym table exists for the base table.
    $base_table = $settings['storage_plugin_settings']['base_table'];
    $linker_table = $base_table . '_synonym';
    $chado = \Drupal::service('tripal_chado.database');
    $schema = $chado->schema();
    $linker_table_def = self::getChadoTableDef($linker_table, $schema);
    if (!$linker_table_def) {
      $form_state->setErrorByName('storage_plugin_settings][linker_table',
          'The selected base table cannot support synonyms.');
    }
    else {
      $linker_fkey_column = self::getChadoForeignKeyColumn($linker_table, $base_table, $schema);
      if ($drupal_10_2) {
        $form_state->setvalue(['field_storage', 'subform', 'settings', 'storage_plugin_settings', 'linker_table'], $linker_table);
        $form_state->setvalue(['field_storage', 'subform', 'settings', 'storage_plugin_settings', 'linker_fkey_column'], $linker_fkey_column);
      }
      else {
        $form_state->setvalue(['settings', 'storage_plugin_settings', 'linker_table'], $linker_table);
        $form_state->setvalue(['settings', 'storage_plugin_settings', 'linker_fkey_column'], $linker_fkey_column);
      }
    }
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
    $value['linker_pkey_id'] = 0;
    $value['linker_base_fkey_id'] = 0;
    $value['linker_synonym_fkey_id'] = 0;
    $value['is_current'] = TRUE;
    $value['is_internal'] = FALSE;
    $value['linker_pub_id'] = 0;
    $value['name'] = 'fred';
    $value['synonym_type'] = 'subspecies';

    return [$value];
  }

  /**
   * {@inheritdoc}
   */
  public static function tripalTypes($field_definition): array {
    $entity_type_id = $field_definition->getTargetEntityTypeId();

    // Get the settings for this field.
    $storage_settings = $field_definition->getSetting('storage_plugin_settings');
    $base_table = $storage_settings['base_table'];
    $linker_table = $storage_settings['linker_table'] ?? '';
    $linker_fkey_column = $storage_settings['linker_fkey_column'] ?? '';

    // If we don't have a base table then we're not ready to specify the
    // properties for this field.
    if (!$base_table or !$linker_table) {
      return [];
    }

    // Determine the primary key of the base table.
    $chado = \Drupal::service('tripal_chado.database');
    $schema = $chado->schema();
    $base_pkey_col = self::getPrimaryKey($base_table, $schema);
    $synonym_table_def = self::getChadoTableDef('synonym', $schema);
    $linker_table_def = self::getChadoTableDef($linker_table, $schema);
    $linker_table_pkey = $linker_table_def['primary key'];
    $cvterm_table_def = self::getChadoTableDef('cvterm', $schema);

    // Create variables to store the terms for the properties. We can use terms
    // from Chado tables if appropriate.
    // Synonym table fields.
    $syn_name_term = self::getColumnTermId('synonym', 'name', 'schema:name');
    $syn_name_len = $synonym_table_def['fields']['name']['size'];
    $syn_type_id_term = self::getColumnTermId('synonym', 'type_id', 'schema:additionalType');
    $syn_type_name_len = $cvterm_table_def['fields']['name']['size'];

    // Synonym linker table fields.
    $linker_fkey_id_term = self::getColumnTermId($linker_table, $linker_fkey_column, self::$record_id_term);
    $linker_synonym_id_term = self::getColumnTermId($linker_table, 'synonym_id', 'schema:alternateName');
    $linker_is_current_term = self::getColumnTermId($linker_table, 'is_current', 'local:is_current');
    $linker_is_internal_term = self::getColumnTermId($linker_table, 'is_internal', 'local:is_internal');
    $linker_pub_id_term = self::getColumnTermId($linker_table, 'pub_id', 'schema:publication');

    // Always store the record id of the base record that this field is
    // associated with in Chado.
    $properties = [];
    $properties[] = new ChadoIntStoragePropertyType($entity_type_id, self::$id, 'record_id', self::$record_id_term, [
      'action' => 'store_id',
      'drupal_store' => TRUE,
      'path' => $base_table . '.' . $base_pkey_col,
    ]);

    //
    // Properties corresponding to the synonym linker table.
    //
    // E.g. feature_synonym.feature_synonym_id.
    $properties[] = new ChadoIntStoragePropertyType($entity_type_id, self::$id, 'linker_pkey_id', $linker_synonym_id_term, [
      'action' => 'store_pkey',
      'drupal_store' => TRUE,
      'path' => $base_table . '.' . $base_pkey_col . '>' . $linker_table . '.' . $linker_table_pkey,
    ]);
    // E.g. feature.feature_id => feature_synonym.feature_id.
    $properties[] = new ChadoIntStoragePropertyType($entity_type_id, self::$id, 'linker_base_fkey_id', $linker_fkey_id_term, [
      'action' => 'store_link',
      'drupal_store' => TRUE,
      'path' => $base_table . '.' . $base_pkey_col . '>' . $linker_table . '.' . $linker_fkey_column,
    ]);
    // E.g. feature_synonym.synonym_id.
    $properties[] = new ChadoIntStoragePropertyType($entity_type_id, self::$id, 'linker_synonym_fkey_id', $linker_fkey_id_term, [
      'action' => 'store',
      'drupal_store' => TRUE,
      'path' => $linker_table . '.synonym_id',
      'delete_if_empty' => TRUE,
      'empty_value' => 0,
    ]);
    // E.g. feature_synonym.is_current.
    $properties[] = new ChadoBoolStoragePropertyType($entity_type_id, self::$id, 'is_current', $linker_is_current_term, [
      'action' => 'store',
      'path' => $linker_table . '.is_current',
      'drupal_store' => FALSE,
      'empty_value' => TRUE,
    ]);
    // E.g. feature_synonym.is_internal.
    $properties[] = new ChadoBoolStoragePropertyType($entity_type_id, self::$id, 'is_internal', $linker_is_internal_term, [
      'action' => 'store',
      'path' => $linker_table . '.is_internal',
      'drupal_store' => FALSE,
      'empty_value' => FALSE,
    ]);
    // E.g. feature_synonym.pub_id.
    $properties[] = new ChadoIntStoragePropertyType($entity_type_id, self::$id, 'linker_pub_id', $linker_pub_id_term, [
      'action' => 'store',
      'path' => $linker_table . '.pub_id',
      'drupal_store' => FALSE,
    ]);

    //
    // Properties corresponding to the synonym table.
    //
    // E.g. feature_synonym.synonym_id>synonym.synonym_id
    // synonym.name as synonym_name.
    $properties[] = new ChadoVarCharStoragePropertyType($entity_type_id, self::$id, 'name', $syn_name_term, $syn_name_len, [
      'action' => 'read_value',
      'path' => $linker_table . '.synonym_id>synonym.synonym_id;name',
      'as' => 'synonym_name',
      'drupal_store' => FALSE,
    ]);
    // E.g. feature_synonym.synonym_id>synonym.synonym_id;synonym.type_id>cvterm.cvterm_id
    // cvterm.name as synonym_type.
    $properties[] = new ChadoVarCharStoragePropertyType($entity_type_id, self::$id, 'synonym_type', $syn_type_id_term, $syn_type_name_len, [
      'action' => 'read_value',
      'path' => $linker_table . '.synonym_id>synonym.synonym_id;synonym.type_id>cvterm.cvterm_id;name',
      'as' => 'synonym_type',
      'drupal_store' => FALSE,
    ]);

    return $properties;
  }

  /**
   * {@inheritDoc}
   *
   * @see \Drupal\tripal_chado\TripalField\ChadoFieldItemBase::isCompatible()
   */
  public function isCompatible(TripalEntityType $entity_type) : bool {
    $compatible = TRUE;

    // Get the base table for the content type.
    $base_table = $entity_type->getThirdPartySetting('tripal', 'chado_base_table');
    $linker_tables = $this->getLinkerTables('synonym', $base_table);
    if (count($linker_tables) < 1) {
      $compatible = FALSE;
    }
    return $compatible;
  }

}
