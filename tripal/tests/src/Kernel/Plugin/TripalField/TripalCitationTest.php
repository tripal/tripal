<?php

namespace Drupal\Tests\tripal\Kernel\Plugin\TripalField;

use Drupal\Tests\tripal_chado\Kernel\ChadoTestKernelBase;
use Drupal\Tests\tripal\Traits\TripalEntityFieldTestTrait;
use Drupal\tripal\Entity\TripalEntity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Tests\tripal_chado\Traits\ChadoFieldTestTrait;
use Drupal\tripal\Plugin\Field\FieldType\TripalCitationTypeItem;

/**
 * Tests the Field Types in the associated Test Info YAML.
 *
 * Specifically focused on create + update actions performed on the entity
 * directly.
 */
#[Group('tripal-field')]
#[RunTestsInSeparateProcesses]
class TripalCitationTest extends ChadoTestKernelBase {

  use ChadoFieldTestTrait;
  use TripalEntityFieldTestTrait;

  /**
   * The theme to use when rendering content in the test environment.
   *
   * @var string
   */
  protected $defaultTheme = 'stark';

  /**
   * The modules that this test depends on.
   *
   * NOTE: since this is a kernel test, these modules are not being installed
   * but are available to be installed.
   *
   * @var array
   */
  protected static $modules = [
    'system',
    'user',
    'path',
    'path_alias',
    'field',
    'datetime',
    'tripal',
    'tripal_chado',
  ];

  /**
   * The test chado connection. It is also set in the container.
   *
   * @var ChadoConnection
   */
  protected object $chado_connection;

  /**
   * The test drupal connection. It is also set in the container.
   *
   * @var object
   */
  protected object $drupal_connection;

  /**
   * The YAML file indicating the scenarios to test and how to setup the enviro.
   *
   * @var string
   */
  protected string $yaml_info_file = __DIR__ . '/TripalCitation-TestInfo.yml';

  /**
   * Describes the environment to setup for this test.
   *
   * Note: This is defined in the YAML file and then set in the setUp() method.
   *
   * @var array
   *   An array with the following keys:
   *   - bundle: an array defining the tripal entity type to create.
   *   - fields: a list of fields to be attached the above bundle.
   */
  protected array $system_under_test;

  /**
   * The TripalEntityType id of the bundle being used in this test.
   *
   * Note: This is defined in the YAML file and then set in the setUp() method.
   *
   * @var string
   */
  protected string $bundle_name;

  /**
   * Describes the scenarios to test.
   *
   * Note: This is defined in the YAML file and then set in the setUp() method.
   *
   * This will be used in combination with the data provider. It can't be
   * accessed directly in the dataProvider due to the way that PHPUnit is
   * setup.
   *
   * @var array
   *  A list of scenarios where each one has the following keys:
   *  - label: A human-readable label for the scenario to be used in assert
   *    messages.
   *  - descrition: A description of the scenario and what you are wanting to
   *    test. This will not be used in the test but is rather there to help
   *    people reading the YAML file and to make it easier to maintain.
   *  - create: An array of the values to be provided when creating a
   *    TripalEntity. There should be a key matching the name of each field in
   *    the system-under-test and it's value should be an array containing all
   *    the property types for that field mapped to a value.
   *  - edit: An array of the values to be provided when updating an existing
   *    TripalEntity. There should be a key matching the name of each field in
   *    the system-under-test and it's value should be an array containing all
   *    the property types for that field mapped to a value.
   */
  protected array $scenarios;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // The Drupal connection will be created in the parent. This is used
    // when checking the Drupal field tables.
    $this->drupal_connection = $this->container->get('database');

    // First retrieve info from the YAML file for this particular test.
    [$this->system_under_test, $this->scenarios] = $this->getTestInfoFromYaml($this->yaml_info_file);
    $this->bundle_name = $this->system_under_test['bundle']['id'];

    // Create the test Chado installation we will be using.
    if (!array_key_exists('chado_version', $this->system_under_test)) {
      $this->system_under_test['chado_version'] = '1.3';
    }

    // Get Chado in place.
    $this->chado_connection = $this->getTestSchema(
      ChadoTestKernelBase::PREPARE_TEST_CHADO,
      $this->system_under_test['chado_version']
    );

    $this->chado_connection->insert('1:contact')
      ->fields([
        'name' => 'John Doe',
      ])
      ->execute();

    $publication_type_id = $this->chado_connection->select('1:cvterm', 'ct')
      ->fields('ct', ['cvterm_id'])
      ->condition('name', 'Journal Article')
      ->execute()
      ->fetchField();

    $citation_term_id = $this->chado_connection->select('1:cvterm', 'ct')
      ->fields('ct', ['cvterm_id'])
      ->condition('name', 'Citation')
      ->execute()
      ->fetchField();

    $pub_id = $this->chado_connection->insert('1:pub')
      ->fields([
        'pub_id' => '2',
        'title' => 'Example publication',
        'uniquename' => 'pub1',
        'type_id' => $publication_type_id,
      ])
      ->execute();

    $this->chado_connection->insert('1:pubprop')
      ->fields([
        'pub_id' => $pub_id,
        'type_id' => $citation_term_id,
        'value' => 'Author. Example publication. 2026.',
        'rank' => 0,
      ])
      ->execute();

    $pub_id = $this->chado_connection->insert('1:pub')
      ->fields([
        'pub_id' => '3',
        'title' => 'New publication',
        'uniquename' => 'pub2',
        'type_id' => $publication_type_id,
      ])
      ->execute();

    $this->chado_connection->insert('1:pubprop')
      ->fields([
        'pub_id' => $pub_id,
        'type_id' => $citation_term_id,
        'value' => 'Author. New publication. 2026.',
        'rank' => 0,
      ])
      ->execute();

    // Next setup the environment according to the system under test.
    $this->setupChadoEntityFieldTestEnvironment($this->system_under_test);
  }

  /**
   * Data Provider: works with the YAML to provide scenarios for testing.
   *
   * @return array
   *   List of scenarios to test where each one matches a key and label in the
   *   associated YAML scenarios.
   */
  public static function provideScenarios() {
    $scenarios = [];

    $scenarios[] = [
      0,
      "When publication is not set",
    ];

    $scenarios[] = [
      1,
      "When publication is set",
    ];

    $scenarios[] = [
      2,
      "When more than one publication is set",
    ];

    return $scenarios;
  }

  /**
   * Tests the field through TripalEntity->save().
   *
   * @param int $current_scenario_key
   *   The key of the scenario in the YAML.
   * @param string $current_scenario_label
   *   The label of the scenario in the YAML.
   *
   * @dataProvider provideScenarios
   */
  #[DataProvider('provideScenarios')]
  public function testFieldTypeCrud(int $current_scenario_key, string $current_scenario_label) {

    // Retrieve the correct scenario.
    $current_scenario = $this->scenarios[$current_scenario_key];
    $this->assertEquals($current_scenario_label, $current_scenario['label'], "We may not have retrieved the expected scenario as the labels did not match.");

    // 1. Create the entity with that value set.
    $entity = TripalEntity::create([
      'title' => $this->randomString(),
      'type' => $this->bundle_name,
    ] + $current_scenario['create']['user_input']);
    $this->assertInstanceOf(TripalEntity::class, $entity, "We were not able to create a piece of tripal content to test our " . $current_scenario['label'] . " scenario.");
    $status = $entity->save();
    $this->assertEquals(SAVED_NEW, $status, "We expected to have saved a new entity for our " . $current_scenario['label'] . " scenario.");

    // @debug print_r($entity->toArray());
    // 2. Load the entity we just created so we can check the values.
    $created_entity = TripalEntity::load($entity->id());
    $this->assertFieldValuesMatch($current_scenario['create']['expected'], $created_entity, $current_scenario['label'] . ' CREATE ');

    // 3. Make changes and then save again.
    foreach ($current_scenario['edit']['user_input'] as $field_name => $new_values) {
      $created_entity->set($field_name, $new_values);
    }
    // @debug print_r($created_entity->toArray());
    $status = $created_entity->save();
    $this->assertEquals(SAVED_UPDATED, $status, "We expected to have updated the existing entity for our " . $current_scenario['label'] . " scenario.");

    // 4. Load the entity we just updated so we can check the values.
    $updated_entity = TripalEntity::load($created_entity->id());
    // @debug print_r($updated_entity->toArray());
    $this->assertFieldValuesMatch($current_scenario['edit']['expected'], $updated_entity, $current_scenario['label'] . ' EDIT ');

    // 5. Lets also check that we can generate a sample value without error.
    $sample_value = TripalCitationTypeItem::generateSampleValue($created_entity->getFieldDefinition('field_citation'));
    $this->assertIsArray($sample_value, "The sample value generated was not an array as expected for our " . $current_scenario['label'] . " scenario.");
    $this->assertArrayHasKey(0, $sample_value, "The sample value generated did not have the expected 0 key for our " . $current_scenario['label'] . " scenario.");
    $this->assertArrayHasKey('value', $sample_value[0], "The sample value generated did not have the expected 'value' key for our " . $current_scenario['label'] . " scenario.");
    $this->assertIsString($sample_value[0]['value'], "The 'value' key in the sample value generated was not a string as expected for our " . $current_scenario['label'] . " scenario.");
  }

  /**
   * Tests the field widget.
   *
   * @param int $current_scenario_key
   *   The key of the scenario in the YAML.
   * @param string $current_scenario_label
   *   The label of the scenario in the YAML.
   *
   * @dataProvider provideScenarios
   */
  #[DataProvider('provideScenarios')]
  public function testWidgetForm(int $current_scenario_key, string $current_scenario_label) {
    $field_name = 'field_citation';

    // Retrieve the correct scenario.
    $current_scenario = $this->scenarios[$current_scenario_key];
    $this->assertEquals($current_scenario_label, $current_scenario['label'], "We may not have retrieved the expected scenario as the labels did not match.");

    // Setup an empty Tripal entity form to interact with (test defaults).
    $form_stuff = $this->setupTripalEntityAddForm($this->bundle_name);
    $form = $form_stuff[1];
    // Retrieve the widget form for the field we are testing.
    $widget_form_element = $form[$field_name]['widget'][0];

    // @debug print_r($widget_form_element);
    // Confirm there are the form elements I expect.
    foreach ($current_scenario['create']['widget'] as $expected_element) {
      $this->assertArrayHasKey($expected_element['key'], $widget_form_element, "The widget form element did not have the expected key for our " . $current_scenario['label'] . " create entity scenario.");
      $element_key = $expected_element['key'];
      foreach ($expected_element as $property_key => $expected_value) {
        if ($property_key !== 'key') {
          $this->assertEquals($expected_value, $widget_form_element[$element_key][$property_key], "The $element_key [ $property_key ] widget form element did not match the value we expected for our " . $current_scenario['label'] . " create entity scenario");
        }
      }
    }

    $entity = TripalEntity::create([
      'title' => $this->randomString(),
      'type' => $this->bundle_name,
    ] + $current_scenario['create']['user_input']);
    $entity->save();

    // @debug print_r($entity->toArray());
    // 2. Load the entity we just created so we can check the values.
    $created_entity = TripalEntity::load($entity->id());

    foreach ($current_scenario['edit']['user_input'] as $edit_field_name => $new_values) {
      $created_entity->set($edit_field_name, $new_values);
    }
    // @debug print_r($created_entity->toArray());
    $created_entity->save();

    $form_stuff = $this->setupTripalEntityEditForm($this->bundle_name, $created_entity);
    $form = $form_stuff[1];

    // Confirm that the widget form element has the expected values when the
    // entity is edited.
    $widget_form_element = $form[$field_name]['widget'][0];
    foreach ($current_scenario['edit']['widget'] as $expected_element) {
      $this->assertArrayHasKey($expected_element['key'], $widget_form_element, "The widget form element did not have the expected key for our " . $current_scenario['label'] . " edit entity scenario.");
      $element_key = $expected_element['key'];
      foreach ($expected_element as $property_key => $expected_value) {
        if ($property_key !== 'key') {
          $this->assertEquals($expected_value, $widget_form_element[$element_key][$property_key], "The $element_key [ $property_key ] widget form element did not match the value we expected for our " . $current_scenario['label'] . " edit entity scenario.");
        }
      }
    }
  }

  /**
   * Tests the formatter.
   *
   * @param int $current_scenario_key
   *   The key of the scenario in the YAML.
   * @param string $current_scenario_label
   *   The label of the scenario in the YAML.
   *
   * @dataProvider provideScenarios
   */
  #[DataProvider('provideScenarios')]
  public function testFormatter(int $current_scenario_key, string $current_scenario_label) {

    // Retrieve the correct scenario.
    $current_scenario = $this->scenarios[$current_scenario_key];
    $this->assertEquals($current_scenario_label, $current_scenario['label'], "We may not have retrieved the expected scenario as the labels did not match.");

    // Create the entity with that value set because we need an entity
    // in order to render it ;-p.
    $entity = TripalEntity::create([
      'title' => $this->randomString(),
      'type' => $this->bundle_name,
    ] + $current_scenario['create']['user_input']);
    $entity->save();

    // Render the field and confirm the output is what we expect.
    $display = [
      'type' => 'default_tripal_citation_type_formatter',
      'label' => 'hidden',
      'settings' => [
        'citation_template' => '[project_contact]. [project_name]. [field_year].',
      ],
    ];
    $rendered = $entity->field_citation->view($display);
    $this->assertIsArray($rendered, "The rendered field was not an array as expected for our " . $current_scenario['label'] . " scenario.");
    foreach ($current_scenario['create']['formatter'] as $expected_key => $expected_value) {
      $this->assertArrayHasKey($expected_key, $rendered, "The rendered field did not have the expected key for our " . $current_scenario['label'] . " scenario.");
      $this->assertEquals($expected_value, $rendered[$expected_key], "The $expected_key element in the rendered field did not match the value we expected for our " . $current_scenario['label'] . " create entity scenario.");
    }

    // @debug print_r($entity->toArray());
    // 2. Load the entity we just created so we can check the values.
    $created_entity = TripalEntity::load($entity->id());

    foreach ($current_scenario['edit']['user_input'] as $edit_field_name => $new_values) {
      $created_entity->set($edit_field_name, $new_values);
    }
    // @debug print_r($created_entity->toArray());
    $created_entity->save();

    $rendered = $created_entity->field_citation->view($display);
    foreach ($current_scenario['edit']['formatter'] as $expected_key => $expected_value) {
      $this->assertArrayHasKey($expected_key, $rendered, "The rendered field did not have the expected key for our " . $current_scenario['label'] . " scenario.");
      $this->assertEquals($expected_value, $rendered[$expected_key], "The $expected_key element in the rendered field did not match the value we expected for our " . $current_scenario['label'] . " edit entity scenario.");
    }
  }

}
