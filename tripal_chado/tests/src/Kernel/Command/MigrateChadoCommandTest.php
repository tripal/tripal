<?php

declare(strict_types=1);

namespace Drupal\Tests\tripal_chado\Kernel\Command;

use Drupal\Tests\tripal_chado\Kernel\ChadoTestKernelBase;
use Drupal\tripal\TripalDBX\TripalDbx;
use Drupal\tripal_chado\Command\MigrateChadoCommand;
use Drupal\tripal_chado\Task\ChadoApplyMigrations;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests the migrated Chado migration command.
 */
#[Group('dr-command')]
#[RunTestsInSeparateProcesses]
class MigrateChadoCommandTest extends ChadoTestKernelBase {

  /**
   * Creates a migration status entry.
   *
   * @param string $status
   *   The migration status.
   * @param int|null $appliedOn
   *   The timestamp when the migration was applied.
   *
   * @return object
   *   The migration status entry.
   */
  private function migration(string $status, ?int $appliedOn = NULL): object {
    return (object) [
      'version' => '1.3.3.013',
      'description' => 'Test migration',
      'applied_on' => $appliedOn,
      'status' => $status,
    ];
  }

  /**
   * Executes a command and checks the exit code and output.
   *
   * @param \Symfony\Component\Console\Command\Command $command
   *   The command to execute.
   * @param array $arguments
   *   The command options.
   * @param int $status
   *   The expected exit code.
   * @param string $message
   *   Expected output text.
   *
   * @return void
   *   No return value.
   */
  private function assertResult(
    Command $command,
    array $arguments,
    int $status,
    string $message,
  ): void {
    $tester = new CommandTester($command);
    $this->assertSame($status, $tester->execute($arguments));
    $this->assertStringContainsString($message, $tester->getDisplay());
  }

  /**
   * Builds a command with mocked dependencies and expected calls.
   *
   * @param bool $schemaExists
   *   Whether the Chado schema exists.
   * @param array $migrations
   *   Migration status entries.
   * @param int $taskCalls
   *   Expected calls to performTask().
   * @param bool $taskSuccess
   *   Whether the migration task succeeds.
   *
   * @return \Drupal\tripal_chado\Command\MigrateChadoCommand
   *   The command to execute.
   */
  private function createCommand(
    bool $schemaExists,
    array $migrations = [],
    int $taskCalls = 0,
    bool $taskSuccess = TRUE,
  ): MigrateChadoCommand {
    $dbx = $this->createMock(TripalDbx::class);
    $dbx->expects($this->once())
      ->method('schemaExists')
      ->with('test_chado')
      ->willReturn($schemaExists);

    $migrator = $this->createMock(ChadoApplyMigrations::class);
    $migrator->expects($schemaExists ? $this->once() : $this->never())
      ->method('setParameters')
      ->with(['input_schemas' => ['test_chado']]);
    $migrator->expects($schemaExists ? $this->once() : $this->never())
      ->method('lookupInstallID')
      ->willReturn(1);
    $migrator->expects($schemaExists ? $this->once() : $this->never())
      ->method('checkMigrationStatus')
      ->willReturn($migrations);
    $migrator->expects($this->exactly($taskCalls))
      ->method('performTask')
      ->willReturn($taskSuccess);

    return new MigrateChadoCommand(
      $this->container->get('config.factory'),
      $this->container->get('date.formatter'),
      $dbx,
      $migrator,
    );
  }

  /**
   * Tests the "tripal-chado:migrate-chado" command without a schema.
   *
   * @return void
   *   No return value.
   */
  public function testMigrateWithoutSchema(): void {
    $config = $this->container->get('config.factory');
    $config->getEditable('tripal_chado.settings')
      ->set('default_schema', '')
      ->save();

    $migrator = $this->createMock(ChadoApplyMigrations::class);
    $migrator->expects($this->never())->method('setParameters');
    $migrator->expects($this->never())->method('performTask');
    $dbx = $this->createMock(TripalDbx::class);
    $dbx->expects($this->never())->method('schemaExists');
    $command = new MigrateChadoCommand(
      $config,
      $this->container->get('date.formatter'),
      $dbx,
      $migrator,
    );
    $this->assertResult(
      $command,
      [],
      Command::FAILURE,
      'Chado schema "" does not exist.',
    );
  }

  /**
   * Tests the "tripal-chado:migrate-chado" command with an unknown schema.
   *
   * @return void
   *   No return value.
   */
  public function testMigrateUnknownSchema(): void {
    $this->assertResult(
      $this->createCommand(FALSE),
      ['--schema-name' => 'test_chado'],
      Command::FAILURE,
      'Chado schema "test_chado" does not exist.',
    );
  }

  /**
   * Tests the "tripal-chado:migrate-chado" command with --list.
   *
   * @return void
   *   No return value.
   */
  public function testMigrateList(): void {
    $this->assertResult(
      $this->createCommand(TRUE, [$this->migration('Pending')]),
      ['--schema-name' => 'test_chado', '--list' => TRUE],
      Command::SUCCESS,
      'Test migration',
    );
  }

  /**
   * Tests the "tripal-chado:migrate-chado" command without pending work.
   *
   * @return void
   *   No return value.
   */
  public function testMigrateNothingPending(): void {
    $this->assertResult(
      $this->createCommand(TRUE, [$this->migration('Successful')]),
      ['--schema-name' => 'test_chado', '--yes' => TRUE],
      Command::SUCCESS,
      'No migrations pending.',
    );
  }

  /**
   * Tests the "tripal-chado:migrate-chado" command when declined.
   *
   * @return void
   *   No return value.
   */
  public function testMigrateCancelled(): void {
    $tester = new CommandTester($this->createCommand(
      TRUE,
      [$this->migration('Pending')],
    ));
    $tester->setInputs(['no']);
    $this->assertSame(Command::SUCCESS, $tester->execute([
      '--schema-name' => 'test_chado',
    ], ['interactive' => TRUE]));
    $this->assertStringContainsString(
      'Migration cancelled.',
      $tester->getDisplay(),
    );
  }

  /**
   * Tests the "tripal-chado:migrate-chado" command on task failure.
   *
   * @return void
   *   No return value.
   */
  public function testMigrateTaskFailure(): void {
    $this->assertResult(
      $this->createCommand(TRUE, [$this->migration('Pending')], 1, FALSE),
      ['--schema-name' => 'test_chado', '--yes' => TRUE],
      Command::FAILURE,
      'Chado migration failed.',
    );
  }

  /**
   * Tests the "tripal-chado:migrate-chado" command on task success.
   *
   * @return void
   *   No return value.
   */
  public function testMigrateTaskSuccess(): void {
    $this->assertResult(
      $this->createCommand(TRUE, [$this->migration('Pending')], 1),
      ['--schema-name' => 'test_chado', '--yes' => TRUE],
      Command::SUCCESS,
      'Chado migrations completed.',
    );
  }

}
