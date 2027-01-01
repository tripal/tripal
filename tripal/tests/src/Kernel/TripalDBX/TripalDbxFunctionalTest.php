<?php

namespace Drupal\Tests\tripal\Kernel\TripalDBX;

use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Config\ConfigFactory;
use Drupal\Core\Config\DatabaseStorage;
use Drupal\Core\Database\Database;
use Drupal\Tests\tripal\Kernel\TripalTestKernelBase;
use Drupal\tripal\TripalDBX\TripalDbx;
use Drupal\tripal\TripalDBX\TripalDbxConnection;
use Drupal\tripal\TripalDBX\TripalDbxSchema;
use Prophecy\Prophecy\ObjectProphecy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests for Tripal DBX tool on a real database.
 *
 * @coversDefaultClass \Drupal\tripal\TripalDBX\TripalDbx
 *
 * @group Tripal
 * @group TripalDBX
 * @group TripalDbxService
 *
 * @covers ::getDrupalSchemaName
 * @covers ::isInvalidSchemaName
 * @covers ::schemaExists
 * @covers ::createSchema
 * @covers ::renameSchema
 * @covers ::cloneSchema
 * @covers ::dropSchema
 * @covers ::getDatabaseSize
 * @covers ::getSchemaSize
 */
#[CoversClass(TripalDbx::class)]
#[CoversMethod(TripalDbx::class, 'getDrupalSchemaName')]
#[CoversMethod(TripalDbx::class, 'isInvalidSchemaName')]
#[CoversMethod(TripalDbx::class, 'schemaExists')]
#[CoversMethod(TripalDbx::class, 'createSchema')]
#[CoversMethod(TripalDbx::class, 'renameSchema')]
#[CoversMethod(TripalDbx::class, 'cloneSchema')]
#[CoversMethod(TripalDbx::class, 'dropSchema')]
#[CoversMethod(TripalDbx::class, 'getDatabaseSize')]
#[CoversMethod(TripalDbx::class, 'getSchemaSize')]
#[Group('tripal-dbx')]
#[RunTestsInSeparateProcesses]
class TripalDbxFunctionalTest extends TripalTestKernelBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['tripal'];

  /**
   * List of tested schemas.
   *
   * Keys are schema names and values are boolean. At test shutdown, when the
   * test schema cleanup method is called, if a schema name is set to TRUE and
   * could not be removed, an error message will be reported.
   * Use: when a temporary test schema is created, it should be added to the
   * list `self::$testSchemas[$schema_name] = TRUE;` and when it has been
   * removed by a test, its value should be set to FALSE, indicating it is ok if
   * it cannot be dropped again `self::$testSchemas[$schema_name] = FALSE;`.
   *
   * @var array
   */
  protected static $testSchemas = [];

  /**
   * A database connection.
   *
   * It should be set if not set in any test function that adds schema names to
   * $testSchemas: `self::$db = self::$db ?? \Drupal::database();`
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected static $db = NULL;

  /**
   * Prophesize config factory object.
   *
   * "pro*" members are prophesize objects while their "non-pro*" equivalent
   * are the revealed objects.
   *
   * @var Prophecy\Prophecy\ObjectProphecy
   */
  protected ObjectProphecy $proConfigFactory;

  /**
   * Revealed config factory object.
   *
   * @var Drupal\Core\Config\ConfigFactory
   */
  protected ConfigFactory $configFactory;

  /**
   * Prophesize config object.
   *
   * @var Prophecy\Prophecy\ObjectProphecy
   */
  protected ObjectProphecy $proConfig;

  /**
   * Revealed config object.
   *
   * @var Drupal\Core\Config\ImmutableConfig
   */
  protected ImmutableConfig $config;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Get original config from Drupal real installation.
    // This is done by getting a connection to the real database first.
    // Then instantiate a new config factory that will use that database through
    // a new instance of config storage using that database.
    // Get Drupal real database.
    $drupal_db = Database::getConnection(
      'default',
      'simpletest_original_default'
    );
    // Instanciate a new config storage.
    $config_storage = new DatabaseStorage(
      $drupal_db,
      'config'
    );
    // Get an event dispatcher.
    $event_dispatcher = \Drupal::service('event_dispatcher');
    // Get a typed config (note: this will use the test config storage).
    $typed_config = \Drupal::service('config.typed');
    // Instanciate a new config factory.
    $config_factory = new ConfigFactory(
      $config_storage,
      $event_dispatcher,
      $typed_config
    );
    // Get real config elements.
    $config = $config_factory->get('tripal.settings');
    $reserved_schema_patterns = $config->get('reserved_schema_patterns');
    $this->assertNotEmpty($reserved_schema_patterns, 'Reserved schema patterns not empty.');
    $test_schema_base_names = $config
      ->get('test_schema_base_names')
      ?? ['default' => '_test_tdbx'];

    // Mock the Config object.
    $this->proConfig = $this->prophesize(ImmutableConfig::class);
    $this->proConfig->get('reserved_schema_patterns')->willReturn(
      [
        // Added when the module is installed.
        'public' => 'Drupal installation',
        // Added from config YAML.
        '_test*' => 'testing purposes',
      ]
      + $reserved_schema_patterns
    );
    $this->proConfig->get('test_schema_base_names')->willReturn(
      $test_schema_base_names
    );
    $this->config = $this->proConfig->reveal();

    // Mock the ConfigFactory service.
    $this->proConfigFactory = $this->prophesize(ConfigFactory::class);
    $this->proConfigFactory->get('tripal.settings')->willReturn($this->config);
    $this->configFactory = $this->proConfigFactory->reveal();

    \Drupal::getContainer()->set('config.factory', $this->configFactory);

    // Hack to clear TripalDbx Service cache on each run.
    $clear = function () {
      TripalDbx::$drupalSchema = NULL;
    };
    $clear->call(new TripalDbx());
  }

  /**
   * {@inheritdoc}
   */
  public static function tearDownAfterClass() :void {
    // Try to cleanup.
    if (isset(self::$db)) {
      $errors = [];
      foreach (self::$testSchemas as $test_schema => $value) {
        try {
          self::$db->query("DROP SCHEMA $test_schema CASCADE;");
        }
        catch (\Exception $e) {
          if ($value) {
            $errors[] =
              'Unable to remove temporary tests schema "'
              . $test_schema
              . '": ' . $e->getMessage();
          }
        }
      }
      if (!empty($errors)) {
        trigger_error(
          implode("\n", $errors),
          E_USER_WARNING
        );
      }
    }
  }

  /**
   * Tests getDrupalSchemaName() method.
   */
  public function testGetDrupalSchemaNameReal() {
    // Get Drupal schema.
    $tripaldbx = new TripalDbx();
    $drupal_schema = $tripaldbx->getDrupalSchemaName();
    $this->assertNotEmpty($drupal_schema, 'Got a schema name.');
  }

  /**
   * Tests isInvalidSchemaName() method.
   */
  public function testIsInvalidSchemaNameReal() {
    // Get Drupal schema.
    $tripaldbx = new TripalDbx();
    $drupal_schema = $tripaldbx->getDrupalSchemaName();
    $invalid = $tripaldbx->isInvalidSchemaName($drupal_schema);
    $this->assertNotEmpty($invalid, 'Drupal schema name is reserved.');

    $valid = $tripaldbx->isInvalidSchemaName('aschema');
    $this->assertEquals('', $valid, 'A regular schema name is allowed.');
  }

  /**
   * Tests schemaExists() method.
   */
  public function testSchemaExistsReal() {

    $tripaldbx = new TripalDbx();
    $exists = $tripaldbx->schemaExists('public');
    $this->assertTrue($exists, 'Schema exists.');

    $exists = $tripaldbx->schemaExists('xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx');
    $this->assertFalse($exists, 'Schema does not exist.');
  }

  /**
   * Tests schemaExists() method.
   */
  public function testSchemaManagementScenario1() {

    $tripaldbx = new TripalDbx();
    $db = \Drupal::database();
    self::$db = self::$db ?? $db;

    // Clear all reserved patterns.
    $tripaldbx->freeSchemaPattern('.*', TRUE);

    // Get test schema  base name for BioDb from (real) settings (see ::setUp).
    $test_schema_base_names = \Drupal::config('tripal.settings')
      ->get('test_schema_base_names');

    // Choose a test schema.
    $test_schema = $test_schema_base_names['default'] . mt_rand(10000000, 99999999);
    self::$testSchemas[$test_schema] = TRUE;
    $test_schema2 = $test_schema_base_names['default'] . mt_rand(10000000, 99999999);
    self::$testSchemas[$test_schema2] = TRUE;

    // Make sure our random test schema does not exist.
    $exists = $tripaldbx->schemaExists($test_schema);
    $this->assertFalse($exists, 'Test schema does not exist.');

    // Create schema.
    $tripaldbx->createSchema($test_schema);
    $exists = $tripaldbx->schemaExists($test_schema);
    $this->assertTrue($exists, 'Test schema created.');

    // Rename schema.
    $tripaldbx->renameSchema($test_schema, $test_schema2);
    $exists = $tripaldbx->schemaExists($test_schema);
    $this->assertFalse($exists, 'Test schema has been renamed.');
    $exists = $tripaldbx->schemaExists($test_schema2);
    $this->assertTrue($exists, 'Test schema 2 is the new test schema.');

    // Test size.
    $ini_size = $tripaldbx->getSchemaSize($test_schema);
    $this->assertEquals(0, $ini_size, 'Test schema does not exist and has a size of 0.');
    $ini_size = $tripaldbx->getSchemaSize($test_schema2);
    $db_size = $tripaldbx->getDatabaseSize($db);
    $this->assertGreaterThan(1000, $db_size, 'Database has a size.');

    $sql = "CREATE TABLE $test_schema2.toto (x int);";
    $ok = $db->query($sql);
    $this->assertNotEmpty($ok, 'Table created in tests schema 2.');
    $sql = "INSERT INTO $test_schema2.toto SELECT * FROM generate_series(0, 100000);";
    $ok = $db->query($sql);
    $this->assertNotEmpty($ok, 'Table created in tests schema 2.');

    $new_size = $tripaldbx->getSchemaSize($test_schema2);
    $this->assertGreaterThan($ini_size, $new_size, 'Test schema 2 has grown.');

    // Clone schema.
    // We first need some mock objects for this.
    // 1. Create the Connection mock.
    $dbmock = $this->getMockBuilder(TripalDbxConnection::class)
      ->setConstructorArgs([$test_schema])
      ->onlyMethods(['getTripalDbxClass', 'findVersion', 'getAvailableInstances', 'schema'])
      ->getMock();
    // 2. Create the schema mock using the connection mock.
    $scmock = $this->getMockBuilder(TripalDbxSchema::class)
      ->setConstructorArgs([$dbmock])
      ->onlyMethods(['getSchemaDef'])
      ->getMock();
    // 3. Ensure the Connection returns the schema mock as its schema object.
    $dbmock
      ->expects($this->atLeast(1))
      ->method('schema')
      ->willReturn($scmock);
    // 4. We need an expectation to satisfy phpunit notices.
    $scmock
      ->expects($this->never())
      ->method('getSchemaDef');

    // Now we actually try out cloning.
    $tripaldbx->cloneSchema($test_schema2, $test_schema, $dbmock);
    $exists = $tripaldbx->schemaExists($test_schema);
    $this->assertTrue($exists, 'Test schema 2 has been cloned into test schema.');
    $exists = $tripaldbx->schemaExists($test_schema2);
    $this->assertTrue($exists, 'Test schema 2 still exist.');

    // Drop schema.
    $tripaldbx->dropSchema($test_schema);
    $exists = $tripaldbx->schemaExists($test_schema);
    $this->assertFalse($exists, 'Test schema removed.');
    $tripaldbx->dropSchema($test_schema2);
    $exists = $tripaldbx->schemaExists($test_schema2);
    $this->assertFalse($exists, 'Test schema 2 removed.');

    self::$testSchemas[$test_schema] = FALSE;
    self::$testSchemas[$test_schema2] = FALSE;
  }

}
