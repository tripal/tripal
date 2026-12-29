<?php

declare(strict_types=1);

namespace Drupal\Tests\tripal_chado\Kernel\Command;

use Drupal\Tests\tripal_chado\Kernel\ChadoTestKernelBase;
use Drupal\tripal\TripalBackendPublish\PluginManager\TripalBackendPublishManager;
use Drupal\tripal\TripalDBX\TripalDbx;
use Drupal\tripal\TripalImporter\PluginManagers\TripalImporterManager;
use Drupal\tripal\TripalPubLibrary\PluginManagers\TripalPubLibraryManager;
use Drupal\tripal_chado\Command\ImportPublicationCommand;
use Drupal\tripal_chado\Command\InstallChadoCommand;
use Drupal\tripal_chado\Command\PublishChadoCommand;
use Drupal\tripal_chado\Command\SetDefaultChadoCommand;
use Drupal\tripal_chado\Command\SetupTestsCommand;
use Drupal\tripal_chado\Command\UnpublishChadoCommand;
use Drupal\tripal_chado\Task\ChadoInstaller;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Console\Exception\RuntimeException;

/**
 * Tests the migrated Tripal Chado Symfony Console commands.
 */
#[Group('dr-command')]
#[RunTestsInSeparateProcesses]
class ChadoCommandsTest extends ChadoTestKernelBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'path',
    'path_alias',
    'field',
    'file',
    'tripal',
    'tripal_chado',
    'views',
  ];

  /**
   * Runs a command and checks its exit status and message.
   *
   * @param \Symfony\Component\Console\Command\Command $command
   *   The command to execute.
   * @param array $arguments
   *   Console arguments and options.
   * @param int $expectedStatus
   *   Expected Symfony Console exit status.
   * @param string $expectedMessage
   *   Text expected in the command output.
   * @param string $context
   *   Optional text for the assertion message.
   *
   * @return void
   *   No return value.
   */
  private function assertCommand(
    Command $command,
    array $arguments,
    int $expectedStatus,
    string $expectedMessage,
    string $context = '',
  ): void {
    $tester = new CommandTester($command);
    $this->assertSame($expectedStatus, $tester->execute($arguments), $context);
    $this->assertStringContainsString($expectedMessage, $tester->getDisplay(), $context);
  }

  /**
   * Verifies Symfony rejects a missing required bundle argument.
   *
   * @param \Symfony\Component\Console\Command\Command $command
   *   The command to test.
   *
   * @return void
   *   No return value.
   */
  private function assertMissingBundle(Command $command): void {
    $tester = new CommandTester($command);
    $this->expectException(RuntimeException::class);
    $tester->execute([]);
  }

  /**
   * Tests the "tripal-chado:setup-tests" command.
   *
   * @return void
   *   No return value.
   */
  public function testSetupTests(): void {
    $this->assertCommand(
      new SetupTestsCommand(),
      [],
      Command::SUCCESS,
      'There is no longer any need to prepare the Chado test environment.',
      'Legacy command only prints an error message',
    );
  }

  /**
   * Tests the "tripal-chado:install-chado" command's version validation.
   *
   * @return void
   *   No return value.
   */
  public function testInstallChado(): void {
    $command = new InstallChadoCommand(
      $this->container->get('config.factory'),
      $this->createMock(ChadoInstaller::class),
    );
    $this->assertCommand($command, [
      '--schema-name' => 'test_chado',
      '--chado-version' => '1.0',
    ], Command::INVALID, 'Only Chado version 1.3 is supported.');
  }

  /**
   * Tests the "tripal-chado:install-chado" command without a schema name.
   *
   * @return void
   *   No return value.
   */
  public function testInstallChadoWithoutSchema(): void {
    // Ensure the default schema is empty, so the option cannot fall back to it.
    $configFactory = $this->container->get('config.factory');
    $configFactory->getEditable('tripal_chado.settings')
      ->set('default_schema', '')
      ->save();

    $installer = $this->createMock(ChadoInstaller::class);
    $installer->expects($this->never())->method('setParameters');
    $installer->expects($this->never())->method('performTask');

    $command = new InstallChadoCommand($configFactory, $installer);

    $this->assertCommand(
      $command,
      [],
      Command::INVALID,
      'No Chado schema name was provided or configured.',
    );
  }

  /**
   * Tests the "tripal-chado:install-chado" command installation.
   *
   * @return void
   *   No return value.
   */
  public function testInstallChadoExecution(): void {
    foreach ([TRUE, FALSE] as $success) {
      $installer = $this->createMock(ChadoInstaller::class);

      $installer->expects($this->once())
        ->method('setParameters')
        ->with([
          'output_schemas' => ['test_chado'],
          'version' => '1.3',
        ]);

      $installer->expects($this->once())
        ->method('performTask')
        ->willReturn($success);

      $command = new InstallChadoCommand(
        $this->container->get('config.factory'),
        $installer,
      );

      $tester = new CommandTester($command);
      $status = $tester->execute([
        '--schema-name' => 'test_chado',
        '--chado-version' => '1.3',
      ]);

      $output = $tester->getDisplay();

      $this->assertStringContainsString(
        'Installing Chado version 1.3 in schema "test_chado".',
        $output,
      );

      if ($success) {
        $this->assertSame(Command::SUCCESS, $status);
        $this->assertStringContainsString(
          'Chado was successfully installed.',
          $output,
        );
      }
      else {
        $this->assertSame(Command::FAILURE, $status);
        $this->assertStringContainsString(
          'Unable to install Chado in schema "test_chado".',
          $output,
        );
      }
    }
  }

  /**
   * Tests the "tripal-chado:set_default_schema" command.
   *
   * @return void
   *   No return value.
   */
  public function testSetDefaultChado(): void {
    $command = new SetDefaultChadoCommand(
      $this->container->get('config.factory'),
      $this->createMock(TripalDbx::class),
    );
    $this->assertCommand(
      $command,
      [],
      Command::INVALID,
      'The --schema-name option is required.',
    );
  }

  /**
   * Tests the "tripal-chado:set_default_schema" command execution.
   *
   * @return void
   *   No return value.
   */
  public function testSetDefaultChadoExecution(): void {
    $schema = 'test_chado';

    foreach ([FALSE, TRUE] as $exists) {
      // Reset the default schema before each test case.
      $configFactory = $this->container->get('config.factory');
      $configFactory->getEditable('tripal_chado.settings')
        ->set('default_schema', '')
        ->save();

      $tripalDbx = $this->createMock(TripalDbx::class);
      $tripalDbx->expects($this->once())
        ->method('schemaExists')
        ->with($schema)
        ->willReturn($exists);

      $command = new SetDefaultChadoCommand(
        $configFactory,
        $tripalDbx,
      );

      $tester = new CommandTester($command);
      $status = $tester->execute([
        '--schema-name' => $schema,
      ]);

      $output = $tester->getDisplay();

      if ($exists) {
        $this->assertSame(Command::SUCCESS, $status);
        $this->assertStringContainsString(
          'Default Chado schema set to "test_chado".',
          $output,
        );

        // Verify that the configuration was updated.
        $this->assertSame(
          $schema,
          $configFactory->get('tripal_chado.settings')
            ->get('default_schema'),
        );
      }
      else {
        $this->assertSame(Command::FAILURE, $status);
        $this->assertStringContainsString(
          'Schema "test_chado" does not exist.',
          $output,
        );

        // Verify that the configuration was not updated.
        $this->assertSame(
          '',
          $configFactory->get('tripal_chado.settings')
            ->get('default_schema'),
        );
      }
    }
  }

  /**
   * Tests the "tripal-chado:import-pub" command's required options.
   *
   * @return void
   *   No return value.
   */
  public function testImportPublication(): void {
    $command = new ImportPublicationCommand(
      $this->container->get('config.factory'),
      $this->container->get('entity_type.manager'),
      $this->createMock(TripalImporterManager::class),
      $this->createMock(TripalPubLibraryManager::class),
    );
    $tester = new CommandTester($command);
    $status = $tester->execute([]);
    $this->assertSame(Command::INVALID, $status);
    $this->assertStringContainsString(
      'Provide --name, --id, or --pmid.',
      $tester->getDisplay(),
    );
  }

  /**
   * Tests the "tripal-chado:publish" command's required bundle.
   *
   * @return void
   *   No return value.
   */
  public function testPublishChado(): void {
    $command = new PublishChadoCommand(
      $this->container->get('config.factory'),
      $this->createMock(TripalBackendPublishManager::class),
    );
    $this->assertMissingBundle($command);
  }

  /**
   * Tests the "tripal-chado:unpublish" command's required bundle.
   *
   * @return void
   *   No return value.
   */
  public function testUnpublishChado(): void {
    $command = new UnpublishChadoCommand(
      $this->container->get('config.factory'),
      $this->createMock(TripalBackendPublishManager::class),
    );
    $this->assertMissingBundle($command);
  }

}
