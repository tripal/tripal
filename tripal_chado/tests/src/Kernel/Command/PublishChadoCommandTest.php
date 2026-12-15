<?php

declare(strict_types=1);

namespace Drupal\Tests\tripal_chado\Kernel\Command;

use Drupal\Tests\tripal_chado\Kernel\ChadoTestKernelBase;
use Drupal\tripal\TripalBackendPublish\PluginManager\TripalBackendPublishManager;
use Drupal\tripal_chado\Command\PublishChadoCommand;
use Drupal\tripal_chado\Plugin\TripalBackendPublish\ChadoPublish;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests input validation for the Chado publishing command.
 */
#[Group('dr-command')]
#[RunTestsInSeparateProcesses]
class PublishChadoCommandTest extends ChadoTestKernelBase {

  /**
   * Creates the command with a manager that must not be called.
   *
   * @return \Drupal\tripal_chado\Command\PublishChadoCommand
   *   The publishing command.
   */
  private function createPublishCommand(): PublishChadoCommand {
    $manager = $this->createMock(TripalBackendPublishManager::class);
    $manager->expects($this->never())->method('createInstance');
    return new PublishChadoCommand(
      $this->container->get('config.factory'),
      $manager,
    );
  }

  /**
   * Checks a rejected "tripal-chado:publish" invocation.
   *
   * @param array $arguments
   *   Command arguments and options.
   * @param string $message
   *   Expected error message.
   *
   * @return void
   *   No return value.
   */
  private function assertInvalid(array $arguments, string $message): void {
    $tester = new CommandTester($this->createPublishCommand());
    $this->assertSame(Command::INVALID, $tester->execute($arguments));
    $this->assertStringContainsString($message, $tester->getDisplay());
  }

  /**
   * Verifies the "tripal-chado:publish" command submits expected options.
   *
   * @param array $arguments
   *   Command arguments and options.
   * @param array $expectedOptions
   *   Expected options passed to the publishing plugin.
   *
   * @return void
   *   No return value.
   */
  private function assertPublished(
    array $arguments,
    array $expectedOptions,
  ): void {
    $plugin = $this->createMock(ChadoPublish::class);
    $plugin->expects($this->once())
      ->method('publish')
      ->with($expectedOptions);

    $manager = $this->createMock(TripalBackendPublishManager::class);
    $manager->expects($this->once())
      ->method('createInstance')
      ->with($expectedOptions['datastore'])
      ->willReturn($plugin);

    $command = new PublishChadoCommand(
      $this->container->get('config.factory'),
      $manager,
    );
    $tester = new CommandTester($command);
    $this->assertSame(Command::SUCCESS, $tester->execute($arguments));
    $this->assertStringContainsString(
      'Publish operation submitted.',
      $tester->getDisplay(),
    );
  }

  /**
   * Tests that the "tripal-chado:publish" command requires a bundle.
   *
   * @return void
   *   No return value.
   */
  public function testPublishRequiresBundle(): void {
    $tester = new CommandTester($this->createPublishCommand());
    $this->expectException(RuntimeException::class);
    $tester->execute([]);
  }

  /**
   * Tests that the "tripal-chado:publish" command requires a schema.
   *
   * @return void
   *   No return value.
   */
  public function testPublishRequiresSchema(): void {
    $config = $this->container->get('config.factory');
    $config->getEditable('tripal_chado.settings')
      ->set('default_schema', '')
      ->save();
    $this->assertInvalid(
      ['bundle' => 'organism'],
      'No Chado schema was provided or configured.',
    );
  }

  /**
   * Provides invalid options for the "tripal-chado:publish" command.
   *
   * @return array
   *   Input options and expected error messages.
   */
  public static function invalidOptionsProvider(): array {
    return [
      'missing migration file' => [
        ['--migration-file' => '/nonexistent/tripal-migration.tsv'],
        'does not exist.',
      ],
      'invalid record IDs' => [
        ['--records' => '1,abc,3'],
        'Records must be comma-separated integer IDs.',
      ],
      'zero batch size' => [
        ['--batch-size' => '0'],
        '--batch-size must be a positive integer.',
      ],
      'negative batch size' => [
        ['--batch-size' => '-5'],
        '--batch-size must be a positive integer.',
      ],
      'non-numeric batch size' => [
        ['--batch-size' => 'abc'],
        '--batch-size must be a positive integer.',
      ],
      'fractional batch size' => [
        ['--batch-size' => '1.5'],
        '--batch-size must be a positive integer.',
      ],
    ];
  }

  /**
   * Tests that the "tripal-chado:publish" command rejects invalid options.
   *
   * @param array $options
   *   Options to pass to the command.
   * @param string $message
   *   Expected error text.
   *
   * @return void
   *   No return value.
   */
  #[DataProvider('invalidOptionsProvider')]
  public function testPublishInvalidOptions(
    array $options,
    string $message,
  ): void {
    $this->assertInvalid(
      ['bundle' => 'organism', '--schema-name' => 'chado'] + $options,
      $message,
    );
  }

  /**
   * Tests that the "tripal-chado:publish" command rejects conflicting options.
   *
   * @return void
   *   No return value.
   */
  public function testPublishRejectsMigrationAndRepublish(): void {
    $path = tempnam(sys_get_temp_dir(), 'tripal_migration_');
    $this->assertNotFalse($path);
    try {
      $this->assertInvalid([
        'bundle' => 'organism',
        '--schema-name' => 'chado',
        '--migration-file' => $path,
        '--republish' => TRUE,
      ], '--republish and --migration-file cannot be combined.');
    }
    finally {
      unlink($path);
    }
  }

  /**
   * Tests that the "tripal-chado:publish" command with default options.
   *
   * @return void
   *   No return value.
   */
  public function testPublishDefaults(): void {
    $this->assertPublished([
      'bundle' => 'organism',
      '--schema-name' => 'chado',
    ], [
      'schema_name' => 'chado',
      'batch_size' => '1000',
      'record_ids' => NULL,
      'republish' => FALSE,
      'migration_file' => '',
      'lenient_migration' => FALSE,
      'bundle' => 'organism',
      'datastore' => 'chado_storage',
      'job' => NULL,
    ]);
  }

  /**
   * Tests that the "tripal-chado:publish" command with explicit options.
   *
   * @return void
   *   No return value.
   */
  public function testPublishExplicitOptions(): void {
    $this->assertPublished([
      'bundle' => 'study',
      '--schema-name' => 'test_chado',
      '--datastore' => 'chado_storage',
      '--batch-size' => '25',
      '--records' => ' 1, 2, , 003, ',
      '--republish' => TRUE,
      '--lenient-migration' => TRUE,
    ], [
      'schema_name' => 'test_chado',
      'batch_size' => '25',
      'record_ids' => ['1', '2', '003'],
      'republish' => TRUE,
      'migration_file' => '',
      'lenient_migration' => TRUE,
      'bundle' => 'study',
      'datastore' => 'chado_storage',
      'job' => NULL,
    ]);
  }

}
