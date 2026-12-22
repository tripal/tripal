<?php

namespace Drupal\tripal_chado\Plugin\Field\FieldType;

use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tripal\TripalField\Attribute\TripalFieldType;
use Drupal\tripal_chado\TripalField\ChadoFieldItemBase;
use Drupal\tripal_chado\TripalStorage\ChadoVarCharStoragePropertyType;
use Drupal\tripal_chado\TripalStorage\ChadoIntStoragePropertyType;
use Drupal\tripal_chado\TripalStorage\ChadoTextStoragePropertyType;
use Drupal\tripal\Entity\TripalEntityType;
use Drupal\core\Form\FormStateInterface;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\tripal\Services\TripalFieldCollection;

/**
 * Plugin implementation of Tripal additional type field type.
 */
#[TripalFieldType(
  id: 'chado_additional_type_type_default',
  category: 'tripal_chado',
  label: new TranslatableMarkup('Chado Type Reference'),
  description: new TranslatableMarkup('A Chado type reference'),
  default_widget: 'chado_additional_type_widget_default',
  default_formatter: 'chado_additional_type_formatter_default',
)]
class ChadoAdditionalTypeTypeDefault extends ChadoFieldItemBase {

  /**
   * The id for this field. Must match the attribute value.
   *
   * @var string
   */
  public static $id = 'chado_additional_type_type_default';

  /**
   * {@inheritdoc}
   */
  public static function mainPropertyName(): ?string {
    // The property that indicates if this field is empty.
    return 'type_id';
  }

  /**
   * {@inheritdoc}
 *
 * @return string
 *   The name of the main display property.
 */
public static function mainDisplayPropertyName(): string {
    // The property to use in the entity title/url.
    return 'term_name';
  }

  /**
   * {@inheritdoc}
 *
 * @return array
 *   The default field settings.
 */
public static function defaultFieldSettings(): array {
    $settings = parent::defaultFieldSettings();
    // If this field needs to set a fixed value, set this to TRUE.
    // It indicates to the publishing step to include this field.
    // If not set, then the publishing step may not be able to find matches
    // for this field based on the fixed value.
    $settings['fixed_value'] = FALSE;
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
    $settings['storage_plugin_settings']['type_table'] = '';
    $settings['storage_plugin_settings']['type_column'] = '';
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

    // Get the Chado table and column this field maps to.
    $settings = $field_definition->getSettings();
    $storage_settings = $settings['storage_plugin_settings'];
    $base_table = $storage_settings['base_table'];
    $type_table = $storage_settings['type_table'] ?? '';

    // Choose a random cvterm.
    $term_id = mt_rand(1, 500);
    $buddy_service = \Drupal::service('tripal_chado.chado_buddy');
    $cvterm_instance = $buddy_service->createInstance('chado_cvterm_buddy', []);
    $cvterm_record = $cvterm_instance->getCvterm(['cvterm.cvterm_id' => $term_id], []);
    $cvterm_record = array_pop($cvterm_record);

    $value['record_id'] = 0;
    if ($type_table != $base_table) {
      $value['prop_id'] = 0;
      $value['link_id'] = 0;
      $value['value'] = '';
    }

    $value['type_id'] = $term_id;
    $value['term_name'] = $cvterm_record->getValue('cvterm.name');
    $value['id_space'] = $cvterm_record->getValue('db.name');
    $value['accession'] = $cvterm_record->getValue('dbxref.accession');

    return [$value];
  }

  /**
   * {@inheritdoc}
   */
  public static function tripalTypes($field_definition): array {
    $entity_type_id = $field_definition->getTargetEntityTypeId();

    // Get the Chado table and column this field maps to.
    $storage_settings = $field_definition->getSetting('storage_plugin_settings');
    $base_table = $storage_settings['base_table'];
    $type_table = $storage_settings['type_table'] ?? '';
    $type_column = $storage_settings['type_column'] ?? '';
    // Type table and column can also be stored as the select element.
    $type_fkey = $storage_settings['type_fkey'] ?? '';
    if ($type_fkey) {
      [$type_table, $type_column] = explode(self::$table_column_delimiter, $type_fkey);
    }

    // If we don't have a base table then we're not ready to specify the
    // properties for this field.
    if (!$base_table or !$type_table) {
      return [];
    }

    // Get the connecting information about the base table and the
    // table where the type is stored. If the base table has a `type_id`
    // column then the base table and the type table are the same. If we
    // are using a prop table to store the type_id then the type table and
    // base table will be different.
    $chado = \Drupal::service('tripal_chado.database');
    $schema = $chado->schema();
    $base_pkey_col = self::getPrimaryKey($base_table, $schema);

    // Create variables to store the terms for the properties. We can use terms
    // from Chado tables if appropriate.
    $type_id_term = self::getColumnTermId($type_table, $type_column, 'rdfs:type');
    $name_term = self::getColumnTermId('cvterm', 'name', 'schema:name');
    $idspace_term = 'SIO:000067';
    $accession_term = self::getColumnTermId('dbxref', 'accession', 'data:2091');

    // Always store the record id of the base record that this field is
    // associated with in Chado.
    $properties = [];
    $properties[] = new ChadoIntStoragePropertyType($entity_type_id, self::$id, 'record_id', self::$record_id_term, [
      'action' => 'store_id',
      'drupal_store' => TRUE,
      'path' => $base_table . '.' . $base_pkey_col,
    ]);

    // If the type table and the base table are not the same then we are
    // storing the type in a prop table and we need the pkey for the prop
    // table, the fkey linking to the base table, and we'll set a value
    // of the type name.
    if ($type_table != $base_table) {
      $type_table_def = self::getChadoTableDef($type_table, $schema);
      $type_pkey_col = $type_table_def['primary key'];
      $type_fkey_col = self::getChadoForeignKeyColumn($type_table, $base_table, $schema);
      $link_term = self::getColumnTermId($type_table, $type_fkey_col, self::$record_id_term);
      $value_term = self::getColumnTermId($type_table, 'value', 'NCIT:C25712');

      // (e.g., analysisprop.analysisprop_id)
      $properties[] = new ChadoIntStoragePropertyType($entity_type_id, self::$id, 'prop_id', self::$record_id_term, [
        'action' => 'store_pkey',
        'drupal_store' => TRUE,
        'path' => $type_table . '.' . $type_pkey_col,
      ]);
      // (e.g., analysisprop.feature_id)
      $properties[] = new ChadoIntStoragePropertyType($entity_type_id, self::$id, 'link_id', $link_term, [
        'action' => 'store_link',
        'path' => $type_table . '.' . $type_fkey_col,
      ]);
      // (e.g., analysisprop.value)
      $properties[] = new ChadoTextStoragePropertyType($entity_type_id, self::$id, 'value', $value_term, [
        'action' => 'store',
        'path' => $type_table . '.value',
      ]);
    }

    // We need to store the numeric cvterm ID for this field.
    // (e.g., feature.type_id or analysisprop.type_id)
    $properties[] = new ChadoIntStoragePropertyType($entity_type_id, self::$id, 'type_id', $type_id_term, [
      'action' => 'store',
      'path' => $type_table . '.' . $type_column,
      'empty_value' => 0,
    ]);

    // This field needs the term name, idspace and accession for proper
    // display of the type.
    $properties[] = new ChadoVarCharStoragePropertyType($entity_type_id, self::$id, 'term_name', $name_term, 128, [
      'action' => 'read_value',
      'path' => $type_table . '.' . $type_column . '>cvterm.cvterm_id;name',
      'as' => 'term_name',
    ]);
    $properties[] = new ChadoVarCharStoragePropertyType($entity_type_id, self::$id, 'id_space', $idspace_term, 128, [
      'action' => 'read_value',
      'path' => $type_table . '.' . $type_column . '>cvterm.cvterm_id;cvterm.dbxref_id>dbxref.dbxref_id;dbxref.db_id>db.db_id;name',
      'as' => 'idSpace',
    ]);
    $properties[] = new ChadoVarCharStoragePropertyType($entity_type_id, self::$id, 'accession', $accession_term, 128, [
      'action' => 'read_value',
      'path' => $type_table . '.' . $type_column . '>cvterm.cvterm_id;cvterm.dbxref_id>dbxref.dbxref_id;accession',
      'as' => 'accession',
    ]);
    return $properties;
  }

  /**
   * {@inheritDoc}
   *
   * @see \Drupal\tripal\TripalField\TripalFieldItemBase::tripalValuesTemplate()
   */
  public function tripalValuesTemplate($field_definition, $default_value = NULL): array {
    $prop_values = parent::tripalValuesTemplate($field_definition, $default_value);

    // The type value is an ontology term ID.  This isn't searchable that way
    // in Chado, so we need to override this function and set the default
    // property values if one is provided.
    $matches = [];
    if ($default_value and preg_match('/^(.+?):(.+?)$/', $default_value, $matches)) {

      $termIdSpace = $matches[1];
      $termAccession = $matches[2];

      /** @var \Drupal\tripal\TripalVocabTerms\PluginManagers\TripalIdSpaceManager $idSpace_manager **/
      /** @var \Drupal\tripal\TripalVocabTerms\TripalIdSpaceBase $idSpace **/
      /** @var \Drupal\tripal\TripalVocabTerms\TripalTerm $term **/
      $idSpace_manager = \Drupal::service('tripal.collection_plugin_manager.idspace');
      $idSpace = $idSpace_manager->loadCollection($termIdSpace);
      $term = $idSpace->getTerm($termAccession);

      foreach ($prop_values as $index => $prop_value) {
        if ($prop_value->getKey() == 'type_id') {
          $prop_values[$index]->setValue($term->getInternalId());
        }
        if ($prop_value->getKey() == 'accession') {
          $prop_values[$index]->setValue($term->getAccession());
        }
        if ($prop_value->getKey() == 'term_name') {
          $prop_values[$index]->setValue($term->getName());
        }
        if ($prop_value->getKey() == 'id_space') {
          $prop_values[$index]->setValue($term->getIdSpace());
        }
      }
    }

    return $prop_values;
  }

  /**
   * {@inheritdoc}
   */
  public function storageSettingsForm(array &$form, FormStateInterface $form_state, $has_data) {
    $elements = parent::storageSettingsForm($form, $form_state, $has_data);

    // Retrieve the base table from the default value set by the parent class.
    $base_table = $elements['storage_plugin_settings']['base_table']['#default_value'];

    // If this is an existing field, retrieve its storage settings.
    $storage_settings = $this->getSetting('storage_plugin_settings');

    $type_table = $storage_settings['type_table'] ?? '';
    $type_column = $storage_settings['type_column'] ?? '';
    $type_fkey = $storage_settings['type_fkey'] ?? '';

    // In the form, table and column will be selected together as a single unit.
    $type_select = $type_fkey;
    if ($type_table and $type_column) {
      $type_select = $type_table . self::$table_column_delimiter . $type_column;
    }

    // Change the ajax callback on the base table select (from the parent form)
    // so that when it is selected, the type table select can be populated with
    // candidate tables.
    $elements['storage_plugin_settings']['base_table']['#ajax'] = [
      'callback' => [$this, 'storageSettingsFormTypeFkeyAjaxCallback'],
      'event' => 'change',
      'progress' => [
        'type' => 'throbber',
        'message' => $this->t('Retrieving type table names...'),
      ],
    ];

    // Element to select combined table and column for the additional type.
    $elements['storage_plugin_settings']['type_fkey'] = [
      '#type' => 'select',
      '#title' => $this->t('Type Table and Column'),
      '#description' => $this->t('Select the table and column that specifies the type for this field. This can be either from the base table, or from a different table with a foreign key to the base table.'),
      '#options' => $this->getTypeFkeys($base_table),
      '#default_value' => $type_select,
      '#required' => TRUE,
      '#disabled' => !$base_table,
      '#prefix' => '<div id="edit-type_fkey">',
      '#suffix' => '</div>',
      '#element_validate' => [[static::class, 'storageSettingsFormValidate']],
    ];

    return $elements;
  }

  /**
   * Form element validation handler for type table and column.
   *
   * @param array $form
   *   The form where the settings form is being included in.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state of the (entire) configuration form.
   */
  public static function storageSettingsFormValidate(array $form, FormStateInterface $form_state) {
    $settings = self::getFormStateSettings($form_state);
    if (!array_key_exists('storage_plugin_settings', $settings)) {
      return;
    }

    // The type table and column are selected as a single value. Separate
    // them, and validate and store each separately.
    $type_fkey = $settings['storage_plugin_settings']['type_fkey'];
    $parts = explode(self::$table_column_delimiter, $type_fkey);
    if (count($parts) != 2 or !$parts[0] or !$parts[1]) {
      $form_state->setErrorByName('storage_plugin_settings][type_fkey',
          'An invalid table and column was selected');
    }
    else {
      // Store the separated table and column in their respective settings
      // variables.
      $form_state->setValue(['field_storage', 'subform', 'settings', 'storage_plugin_settings', 'type_table'], $parts[0]);
      $form_state->setValue(['field_storage', 'subform', 'settings', 'storage_plugin_settings', 'type_column'], $parts[1]);
    }
  }

  /**
   * Save the chado table.column of the bundle term in the entity.
   *
   * Note: This third-party setting is used for publish.
   *
   * @param string $bundle
   *   The bundle identifier, e.g. "analysis" or "project".
   * @param string $type_table
   *   The table where the term is stored, usually the base table or prop table.
   * @param string $type_column
   *   The name of the column where the term is stored. Default: "type_id".
   */
  public static function setEntityBundleType(string $bundle, string $type_table, string $type_column = 'type_id') {
    /** @var \Drupal\Core\Entity\EntityTypeManager $entity_type_manager **/
    $entity_type_manager = \Drupal::entityTypeManager();
    /** @var \Drupal\tripal\Entity\TripalEntityType $entity_type **/
    $entity_type = $entity_type_manager->getStorage('tripal_entity_type')->load($bundle);

    $entity_type->setThirdPartySetting('tripal', 'bundle_type_table', $type_table);
    $entity_type->setThirdPartySetting('tripal', 'bundle_type_column', $type_column);
    $entity_type->save();
  }

  /**
   * {@inheritdoc}
   */
  public function fieldSettingsForm(array $form, FormStateInterface $form_state): array {
    $elements = parent::fieldSettingsForm($form, $form_state);

    // We add a checkbox to allow specifying that this field will be used
    // to specify a term that is used to define the bundle, allowing a subset
    // of content from a given base table to be published.
    $fixed_value = $this->getSetting('fixed_value');
    $elements['field_term_fs']['fixed_value'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('This term defines the bundle'),
      '#description' => $this->t('Check this box to indicate that the term for this field is used to define the term for the bundle. For example, the "gene (SO:0000704)" term defines the "Gene" bundle based on the "feature" table.'),
      '#default_value' => $fixed_value ? 1 : 0,
      '#element_validate' => [[static::class, 'fixedValueFieldValidate']],
    ];
    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public static function fixedValueFieldValidate(array $form, FormStateInterface $form_state) {

    $settings = $form_state->getValue('settings');
    $storage_settings = $settings['storage_plugin_settings'] ?? [];
    $type_table = $storage_settings['type_table'] ?? '';
    $type_column = $storage_settings['type_column'] ?? '';
    $fixed_value = $settings['field_term_fs']['fixed_value'];

    $form_state_storage = $form_state->getStorage();
    $bundle = $form_state_storage['bundle'];
    if ($fixed_value) {
      // The fixed value from the form checkbox is just a boolean,
      // convert it to the term when saving.
      $fixed_value = $settings['termIdSpace'] . ':' . $settings['termAccession'];
      $bundle_entity = TripalEntityType::load($bundle);
      $bundle_term = $bundle_entity->getTermIdSpace() . ':' . $bundle_entity->getTermAccession();
      if ($fixed_value != $bundle_term) {
        $form_state->setErrorByName('settings][field_term_fs][vocabulary_term',
            $this->t('The "Controlled Vocabulary Term" must be the same term as the bundle term (@bundle_term) when "This term defines the bundle" is set',
            ['@bundle_term' => $bundle_term]));
      }
      else {
        $form_state->setValue(['settings', 'fixed_value'], $fixed_value);
        // Also store the fixed value storage location in the entity.
        self::setEntityBundleType($bundle, $type_table, $type_column);
      }
    }
    else {
      $form_state->setValue(['settings', 'fixed_value'], 0);
      self::setEntityBundleType($bundle, '', '');
    }

  }

  /**
   * Return a list of candidate type tables.
   *
   * This is done by returning tables that have a foreign key to our
   * $base_table, and have a column with a foreign key to cvterm. These
   * tables+columns are returned in an alphabetized list ready to use in a
   * form select, with the base table, if present, included at the top.
   *
   * @param string $base_table
   *   The Chado base table being used for this field.
   */
  protected function getTypeFkeys($base_table) {
    $type_fkeys = [];

    // On the initial presentation of the form, the base table
    // is not yet know. We will return here again from the ajax
    // callback once that has been selected.
    if (!$base_table) {
      $type_fkeys[''] = '-- Select base table first --';
    }
    else {
      $chado = \Drupal::service('tripal_chado.database');
      $schema = $chado->schema();

      // Get a list of tables with foreign keys to selected $base_table.
      $base_schema_def = self::getChadoTableDef($base_table, $schema);
      $fkey_list = $base_schema_def['referring_tables'] ?? [];
      asort($fkey_list);

      // Include the base table at the top of the sorted list
      // since it is the most likely table to select.
      array_unshift($fkey_list, $base_table);

      // For each of these tables, if there is a column with a foreign key
      // to the cvterm table, return table+column, formatted for use in the
      // form select.
      foreach ($fkey_list as $type_table) {
        $fk_def = self::getChadoForeignKeyDef($type_table, 'cvterm', $schema);
        if ($fk_def) {
          foreach ($fk_def['columns'] as $left_column => $right_column) {
            $fkey = $type_table . self::$table_column_delimiter . $left_column;
            $type_fkeys[$fkey] = $fkey;
          }
        }
      }

      // If no foreign keys were found, we can't use this field
      // for this base table. Add a message.
      if (!count($type_fkeys)) {
        $type_fkeys[''] = '-- No options available for this base table --';
      }
      if (count($type_fkeys) > 1) {
        $type_fkeys = ['' => '- Select table and column -'] + $type_fkeys;
      }
    }

    return $type_fkeys;
  }

  /**
   * Ajax callback to update the type table+column select.
   *
   * This is needed because the select can't be populated until we know
   * the base table.
   *
   * @param array $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state object.
   */
  public function storageSettingsFormTypeFkeyAjaxCallback($form, &$form_state) {
    $response = new AjaxResponse();
    $response->addCommand(new ReplaceCommand('#edit-type_fkey', $form['settings']['storage_plugin_settings']['type_fkey']));
    return $response;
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

    /** @var \Drupal\tripal_chado\Database\ChadoConnection $chado **/
    $chado = \Drupal::service('tripal_chado.database');
    $schema = $chado->schema();

    // If the base table has a 'type_id' column, then it is compatible.
    $base_table_def = self::getChadoTableDef($base_table, $schema);
    if (isset($base_table_def['fields']['type_id'])) {
      $compatible = TRUE;
    }

    if ($schema->tableExists($base_table . 'prop')) {
      $prop_def = self::getChadoTableDef($base_table . 'prop', $schema);
      // If the property table exists, and has a foreign key to the base table,
      // then this content type is compatible.
      if ($prop_def) {
        if (array_key_exists($base_table, $prop_def['foreign keys'])) {
          $compatible = TRUE;
        }
      }
    }

    return $compatible;
  }

  /**
   * {@inheritDoc}
   *
   * @see \Drupal\tripal\TripalField\Interfaces\TripalFieldItemInterface::discover()
   */
  public static function discover(TripalEntityType $bundle, string $field_id, array $field_types, array $field_instances, array $options = []): array {

    // Initialize with an empty field list.
    $field_list = [];

    // Make sure the base table setting exists.
    $base_table = $bundle->getThirdPartySetting('tripal', 'chado_base_table');
    if (!$base_table) {
      return $field_list;
    }

    /** @var \Drupal\tripal_chado\Database\ChadoConnection $chado **/
    $chado = \Drupal::service('tripal_chado.database');
    $schema = $chado->schema();

    // For this field, we need either a "type_id" column in the base table,
    // or else have it specified in a property table. Sometimes we have both.
    $type_table = NULL;
    $type_column = NULL;
    $base_table_def = self::getChadoTableDef($base_table, $schema);
    $base_type_column = 'type_id';
    $base_type_id = $base_table_def['fields'][$base_type_column] ?? NULL;
    $prop_type_id = NULL;
    if ($base_type_id) {
      $type_table = $base_table;
      $type_column = $base_type_column;
    }
    else {
      $prop_table = $base_table . 'prop';
      $prop_type_column = 'type_id';
      if ($chado->schema()->tableExists($prop_table)) {
        $prop_table_def = self::getChadoTableDef($prop_table, $schema);
        $prop_type_id = $prop_table_def['fields'][$prop_type_column] ?? NULL;
        if ($prop_type_id) {
          $type_table = $prop_table;
          $type_column = $prop_type_column;
        }
      }
    }

    // If neither of these two type_ids are present, then this field
    // is not discoverable for the base table.
    if (!$type_table) {
      return $field_list;
    }

    // Check for existing fields of this type.
    if (array_key_exists(self::$id, $field_types)) {
      // If an existing field exists, then add it to the field list and return.
      foreach ($field_instances as $instance) {
        if ($instance->getType() == self::$id) {
          $field_list[] = TripalFieldCollection::getFieldArrayFromFieldInstance($instance);
        }
      }
      if ($field_list) {
        return $field_list;
      }
    }

    // Create a field entry in the list.
    $termIdSpace = $bundle->getTermIdSpace();
    $termAccession = $bundle->getTermAccession();
    $fixed_value = $termIdSpace . ':' . $termAccession;
    // This discovered field is unchecked by default, issue #2033.
    $field_list[] = [
      'name' => self::generateFieldName($bundle, 'type', 0),
      'content_type' => $bundle->getID(),
      'label' => 'Type',
      'type' => self::$id,
      'description' => 'This field specifies the controlled vocabulary term'
      . ' for this content type as "' . $fixed_value . '"',
      'cardinality' => 1,
      'required' => TRUE,
      'checked' => FALSE,
      'storage_settings' => [
        'storage_plugin_id' => 'chado_storage',
        'storage_plugin_settings' => [
          'base_table' => $base_table,
          'type_table' => $type_table,
          'type_column' => $type_column,
        ],
      ],
      'settings' => [
        'termIdSpace' => $termIdSpace,
        'termAccession' => $termAccession,
        'fixed_value' => $fixed_value,
      ],
      'display' => [
        'view' => [
          'default' => [
            'region' => 'content',
            'label' => 'above',
            'weight' => 10,
          ],
        ],
        'form' => [
          'default' => [
            'region' => 'content',
            'weight' => 10,
          ],
        ],
      ],
    ];

    // The parent class adds collection plugin IDs.
    $field_list = self::discoverPostprocess($field_list);
    return $field_list;
  }

}
