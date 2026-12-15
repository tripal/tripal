<?php

declare(strict_types=1);

namespace Drupal\Tests\tripal_chado\Kernel\Command;

use Drupal\Tests\tripal_chado\Kernel\ChadoTestKernelBase;
use Drupal\tripal\TripalBackendPublish\PluginManager\TripalBackendPublishManager;
use Drupal\tripal_chado\Command\UnpublishChadoCommand;
use Drupal\tripal_chado\Plugin\TripalBackendPublish\ChadoPublish;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests the migrated Chado unpublish command.
 */
#[Group('dr-command')]
#[RunTestsInSeparateProcesses]
class UnpublishChadoCommandTest extends ChadoTestKernelBase {

  /**
   * Creates a command whose publishing manager must not be called.
   *
   * @return \Drupal\tripal_chado\Command\UnpublishChadoCommand
   *   The command to test.
   */
  private function createUnpublishCommand(): UnpublishChadoCommand {
    $manager = $this->createMock(TripalBackendPublishManager::class);
    $manager->expects($this->never())->method('createInstance');
    return new UnpublishChadoCommand(
      $this->container->get('config.factory'),
      $manager,
    );
  }

  /**
   * Tests the "tripal-chado:unpublish" command requires a bundle.
   *
   * @return void
   *   No return value.
   */
  public function testUnpublishRequiresBundle(): void {
    $tester = new CommandTester($this->createUnpublishCommand());
    $this->expectException(RuntimeException::class);
    $tester->execute([]);
  }

  /**
   * Tests the "tripal-chado:unpublish" command requires a schema.
   *
   * @return void
   *   No return value.
   */
  public function testUnpublishRequiresSchema(): void {
    $configFactory = $this->container->get('config.factory');
    $configFactory->getEditable('tripal_chado.settings')
      ->set('default_schema', '')
      ->save();
    $this->assertInvalid(
      ['bundle' => 'organism'],
      'No Chado schema was provided or configured.',
    );
  }

  /**
   * Provides invalid record ID lists for the "tripal-chado:unpublish" command.
   *
   * @return array
   *   Invalid record lists and expected error messages.
   */
  public static function invalidRecordsProvider(): array {
    return [
      'letters' => ['1,abc,3'],
      'negative ID' => ['-1,2'],
      'fractional ID' => ['1.5,2'],
    ];
  }

  /**
   * Tests the "tripal-chado:unpublish" command rejects invalid record IDs.
   *
   * @param string $records
   *   The invalid record ID list.
   *
   * @return void
   *   No return value.
   */
  #[DataProvider('invalidRecordsProvider')]
  public function testUnpublishInvalidRecords(string $records): void {
    $this->assertInvalid([
      'bundle' => 'organism',
      '--schema-name' => 'chado',
      '--records' => $records,
    ], 'Records must be comma-separated integer IDs.');
  }

  /**
   * Tests the "tripal-chado:unpublish" command with default options.
   *
   * @return void
   *   No return value.
   */
  public function testUnpublishOrphans(): void {
    $this->assertUnpublished([
      'bundle' => 'organism',
      '--schema-name' => 'chado',
    ], [
      'schema_name' => 'chado',
      'orphaned' => TRUE,
      'record_ids' => NULL,
      'unpublish' => TRUE,
      'bundle' => 'organism',
      'datastore' => 'chado_storage',
      'job' => NULL,
    ]);
  }

  /**
   * Tests the "tripal-chado:unpublish" command with the --all option.
   *
   * @return void
   *   No return value.
   */
  public function testUnpublishAll(): void {
    $this->assertUnpublished([
      'bundle' => 'study',
      '--schema-name' => 'test_chado',
      '--all' => TRUE,
    ], [
      'schema_name' => 'test_chado',
      'orphaned' => FALSE,
      'record_ids' => NULL,
      'unpublish' => TRUE,
      'bundle' => 'study',
      'datastore' => 'chado_storage',
      'job' => NULL,
    ]);
  }

  /**
   * Tests the "tripal-chado:unpublish" command with record IDs.
   *
   * @return void
   *   No return value.
   */
  public function testUnpublishRecords(): void {
    $this->assertUnpublished([
      'bundle' => 'contact',
      '--schema-name' => 'test_chado',
      '--datastore' => 'test_datastore',
      '--records' => ' 1, 2, , 003, ',
    ], [
      'schema_name' => 'test_chado',
      'orphaned' => FALSE,
      'record_ids' => ['1', '2', '003'],
      'unpublish' => TRUE,
      'bundle' => 'contact',
      'datastore' => 'test_datastore',
      'job' => NULL,
    ]);
  }

  /**
   * Checks rejected "tripal-chado:unpublish" arguments.
   *
   * @param array $arguments
   *   Command arguments and options.
   * @param string $message
   *   Expected error text.
   *
   * @return void
   *   No return value.
   */
  private function assertInvalid(array $arguments, string $message): void {
    $tester = new CommandTester($this->createUnpublishCommand());
    $this->assertSame(Command::INVALID, $tester->execute($arguments));
    $this->assertStringContainsString($message, $tester->getDisplay());
  }

  /**
   * Verifies the "tripal-chado:unpublish" command submits expected options.
   *
   * @param array $arguments
   *   Command arguments and options.
   * @param array $expectedOptions
   *   Expected options passed to the publishing plugin.
   *
   * @return void
   *   No return value.
   */
  private function assertUnpublished(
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

    $command = new UnpublishChadoCommand(
      $this->container->get('config.factory'),
      $manager,
    );
    $tester = new CommandTester($command);
    $this->assertSame(Command::SUCCESS, $tester->execute($arguments));
    $this->assertStringContainsString(
      'Unpublish operation submitted.',
      $tester->getDisplay(),
    );
  }

}
