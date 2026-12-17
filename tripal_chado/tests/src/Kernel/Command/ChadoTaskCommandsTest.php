<?php

declare(strict_types=1);

namespace Drupal\Tests\tripal_chado\Kernel\Command;

use Drupal\Tests\tripal_chado\Kernel\ChadoTestKernelBase;
use Drupal\tripal_chado\Command\AddChadoCommand;
use Drupal\tripal_chado\Command\DropChadoCommand;
use Drupal\tripal_chado\Command\PrepareChadoCommand;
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
    $this->assertSame($status, $tester->execute($arguments), $context);
    $this->assertStringContainsString($message, $tester->getDisplay(), $context);
  }

  /**
   * Tests the "tripal-chado:add_to_tripal" command.
   *
   * @return void
   *   No return value.
   */
  public function testAddChado(): void {
    foreach ([FALSE, TRUE] as $success) {
      $integrator = $this->createMock(ChadoIntegrator::class);
      $integrator->expects($this->once())
        ->method('setParameters')
        ->with(['input_schemas' => ['example_chado']]);
      $integrator->expects($this->once())
        ->method('performTask')
        ->willReturn($success);
      $command = new AddChadoCommand(
        $this->container->get('config.factory'),
        $integrator,
      );
      $this->assertResult(
        $command,
        ['--schema-name' => 'example_chado'],
        $success ? Command::SUCCESS : Command::FAILURE,
        $success ? 'Added schema' : 'Failed to add schema',
      );
    }
  }

  /**
   * Tests the "tripal-chado:add_to_tripal" command without a schema name.
   *
   * @return void
   *   No return value.
   */
  public function testAddChadoWithoutSchema(): void {
    // Ensure the default schema is empty, so the option cannot fall back to it.
    $configFactory = $this->container->get('config.factory');
    $configFactory->getEditable('tripal_chado.settings')
      ->set('default_schema', '')
      ->save();

    $integrator = $this->createMock(ChadoIntegrator::class);
    $integrator->expects($this->never())->method('setParameters');
    $integrator->expects($this->never())->method('performTask');

    $command = new AddChadoCommand($configFactory, $integrator);
    $this->assertResult(
      $command,
      [],
      Command::INVALID,
      'No schema name was provided or configured.',
    );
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
   * Tests the "tripal-chado:prepare" command without a schema name.
   *
   * @return void
   *   No return value.
   */
  public function testPrepareChadoWithoutSchema(): void {
    // Ensure the default schema is empty, so the option cannot fall back to it.
    $configFactory = $this->container->get('config.factory');
    $configFactory->getEditable('tripal_chado.settings')
      ->set('default_schema', '')
      ->save();

    $preparer = $this->createMock(ChadoPreparer::class);
    $preparer->expects($this->never())->method('setParameters');
    $preparer->expects($this->never())->method('performTask');

    $command = new PrepareChadoCommand($configFactory, $preparer);

    $this->assertResult(
      $command,
      [],
      Command::INVALID,
      'No Chado schema name was provided or configured.',
    );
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
   * Tests the "tripal-chado:drop-chado" command without a schema name.
   *
   * @return void
   *   No return value.
   */
  public function testDropChadoWithoutSchema(): void {
    // Ensure the default schema is empty, so the option cannot fall back to it.
    $configFactory = $this->container->get('config.factory');
    $configFactory->getEditable('tripal_chado.settings')
      ->set('default_schema', '')
      ->save();

    $remover = $this->createMock(ChadoRemover::class);
    $remover->expects($this->never())->method('setParameters');
    $remover->expects($this->never())->method('performTask');

    $command = new DropChadoCommand($configFactory, $remover);

    $this->assertResult(
      $command,
      [],
      Command::INVALID,
      'No schema name was provided or configured.',
    );
  }

}
