<?php

declare(strict_types=1);

namespace Drupal\Tests\tripal_chado\Kernel\Command;

use Drupal\Tests\tripal_chado\Kernel\ChadoTestKernelBase;
use Drupal\tripal\TripalDBX\TripalDbx;
use Drupal\tripal_chado\Command\AddChadoCommand;
use Drupal\tripal_chado\Command\DropChadoCommand;
use Drupal\tripal_chado\Command\PopulateMviewCommand;
use Drupal\tripal_chado\Command\PrepareChadoCommand;
use Drupal\tripal_chado\Services\ChadoMviewsManager;
use Drupal\tripal_chado\Task\ChadoIntegrator;
use Drupal\tripal_chado\Task\ChadoPreparer;
use Drupal\tripal_chado\Task\ChadoRemover;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests Chado task command success and failure paths.
 */
#[Group('dr-command')]
#[RunTestsInSeparateProcesses]
class ChadoTaskCommandsTest extends ChadoTestKernelBase {

  /**
   * Runs a command and checks its result.
   *
   * @param \Symfony\Component\Console\Command\Command $command
   *   The command to execute.
   * @param array $arguments
   *   Command arguments and options.
   * @param int $status
   *   Expected exit status.
   * @param string $message
   *   Expected output fragment.
   * @param string $context
   *   Optional text for the assertion message.
   *
   * @return void
   *   No return value.
   */
  private function assertResult(
    Command $command,
    array $arguments,
    int $status,
    string $message,
    string $context = '',
  ): void {
    $tester = new CommandTester($command);
#    $this->assertSame($status, $tester->execute($arguments), $context);
$x = $tester->execute($arguments); print "\nCP1:"; var_dump($x); $this->assertSame($status, $x, $context);
    $this->assertStringContainsString($message, $tester->getDisplay(), $context);
  }

  /**
   * Tests the "tripal-chado:add_to_tripal" command.
   *
   * @return void
   *   No return value.
   */
  public function testAddChado(): void {
    $scenarios = [
#      0 => [
#        'schema' => 'example_chado',
#        'success' => FALSE,
#        'perform' => $this->once(),
#        'code' => Command::FAILURE,
#        'output' => 'Failed to add schema',
#      ],
#      1 => [
#        'schema' => 'example_chado',
#        'success' => TRUE,
#        'perform' => $this->once(),
#        'code' => Command::SUCCESS,
#        'output' => 'Added schema',
#      ],
      2 => [
        'schema' => '',
        'success' => FALSE,
        'perform' => $this->never(),
        'code' => Command::INVALID,
        'output' => 'No schema name was provided or configured',
      ],
    ];
#    foreach ([FALSE, TRUE] as $success) {
    foreach ($scenarios as $scenario) {
      $integrator = $this->createMock(ChadoIntegrator::class);
      $integrator->expects($this->once())
        ->method('setParameters')
#        ->with(['input_schemas' => ['example_chado']]);
        ->with(['input_schemas' => [$scenario['schema']]]);
#      $integrator->expects($this->once())
      $integrator->expects($scenario['perform'])
#      $integrator->expects($this->never())
        ->method('performTask')
        ->willReturn($scenario['success']);
      $command = new AddChadoCommand(
        $this->container->get('config.factory'),
        $integrator,
      );
print "\nCP2 schema \"" . $scenario['schema'] . "\" success ";var_dump($scenario['success']);
      $this->assertResult(
        $command,
#        ['--schema-name' => 'example_chado'],
        ['--schema-name' => $scenario['schema']],
        $scenario['code'],
#uccess ? Command::SUCCESS : Command::FAILURE,
        $scenario['output'],
#uccess ? 'Added schema' : 'Failed to add schema',
      );
    }
  }

  /**
   * Tests the "tripal-chado:prepare" command.
   *
   * @return void
   *   No return value.
   */
  public function testPrepareChado(): void {
    foreach ([FALSE, TRUE] as $success) {
      $preparer = $this->createMock(ChadoPreparer::class);
      $preparer->expects($this->once())
        ->method('setParameters')
        ->with(['output_schemas' => ['example_chado']]);
      $preparer->expects($this->once())
        ->method('performTask')
        ->willReturn($success);
      $command = new PrepareChadoCommand(
        $this->container->get('config.factory'),
        $preparer,
      );
      $this->assertResult(
        $command,
        ['--schema-name' => 'example_chado'],
        $success ? Command::SUCCESS : Command::FAILURE,
        $success ? 'Preparation complete.' : 'Unable to prepare Chado',
      );
    }
  }

  /**
   * Tests the "tripal-chado:drop-chado" command.
   *
   * @return void
   *   No return value.
   */
  public function testDropChado(): void {
    foreach ([FALSE, TRUE] as $success) {
      $remover = $this->createMock(ChadoRemover::class);
      $remover->expects($this->once())
        ->method('setParameters')
        ->with(['output_schemas' => ['example_chado']]);
      $remover->expects($this->once())
        ->method('performTask')
        ->willReturn($success);
      $command = new DropChadoCommand(
        $this->container->get('config.factory'),
        $remover,
      );
      $this->assertResult(
        $command,
        ['--schema-name' => 'example_chado'],
        $success ? Command::SUCCESS : Command::FAILURE,
        $success ? 'was dropped.' : 'Unable to drop Chado schema',
      );
    }
  }

  /**
   * Tests the "tripal-chado:populate-mview" command's validation.
   *
   * @return void
   *   No return value.
   */
  public function testPopulateMviewValidation(): void {
    $dbx = $this->createMock(TripalDbx::class);
    $dbx->method('schemaExists')->willReturn(TRUE);
    $manager = $this->createMock(ChadoMviewsManager::class);
    $command = new PopulateMviewCommand(
      $this->container->get('config.factory'),
      $dbx,
      $manager,
    );
    $this->assertResult(
      $command,
      ['--schema-name' => 'example_chado'],
      Command::INVALID,
      'Provide a materialized view name or use --all or --list.',
    );
  }

}
