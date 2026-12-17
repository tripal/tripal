<?php

declare(strict_types=1);

namespace Drupal\Tests\tripal_chado\Kernel\Command;

use Drupal\Tests\tripal_chado\Kernel\ChadoTestKernelBase;
use Drupal\tripal\TripalDBX\TripalDbx;
use Drupal\tripal_chado\Command\PopulateMviewCommand;
use Drupal\tripal_chado\Services\ChadoMviewsManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests the Chado materialized-view population command.
 */
#[Group('dr-command')]
#[RunTestsInSeparateProcesses]
class PopulateMviewCommandTest extends ChadoTestKernelBase {

  /**
   * Creates a command with mocked schema and materialized-view services.
   *
   * @param bool $schemaExists
   *   Whether the schema exists.
   * @param array $available
   *   Available materialized-view names.
   *
   * @return array
   *   The command and the materialized-view manager mock.
   */
  private function createCommand(
    bool $schemaExists = TRUE,
    array $available = [],
  ): array {
    $dbx = $this->createMock(TripalDbx::class);
    $dbx->expects($this->once())
      ->method('schemaExists')
      ->with('test_chado')
      ->willReturn($schemaExists);

    $manager = $this->createMock(ChadoMviewsManager::class);
    $manager->expects($schemaExists ? $this->once() : $this->never())
      ->method('getTables')
      ->with('test_chado')
      ->willReturn($available);

    $command = new PopulateMviewCommand(
      $this->container->get('config.factory'),
      $dbx,
      $manager,
    );
    return [$command, $manager];
  }

  /**
   * Executes a command and verifies its status and output.
   *
   * @param \Symfony\Component\Console\Command\Command $command
   *   The command to execute.
   * @param array $arguments
   *   Command arguments and options.
   * @param int $status
   *   Expected exit code.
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
   * Verifies that materialized views are populated as requested.
   *
   * @param array $arguments
   *   The command arguments and options.
   * @param array $names
   *   The materialized views expected to be populated.
   * @param bool $timed
   *   Whether timing output is expected.
   * @param bool $invalidName
   *   Whether an unknown view is also requested.
   *
   * @return void
   *   No return value.
   */
  private function assertPopulates(
    array $arguments,
    array $names,
    bool $timed = FALSE,
    bool $invalidName = FALSE,
  ): void {
    [$command, $manager] = $this->createCommand(TRUE, [
      'first_mview',
      'second_mview',
    ]);

    // loadByName() has no declared return type. The command only needs
    // an object with a populate() method.
    $mviews = [];
    foreach ($names as $name) {
      $mview = $this->createMock(PopulateMviewTestStub::class);
      $mview->expects($this->once())->method('populate');
      $mviews[$name] = $mview;
    }

    $manager->expects($this->exactly(count($names)))
      ->method('loadByName')
      ->willReturnCallback(function ($name, $schema) use ($mviews) {
        $this->assertSame('test_chado', $schema);
        $this->assertArrayHasKey($name, $mviews);
        return $mviews[$name];
      });

    $tester = new CommandTester($command);
    $this->assertSame(
      $invalidName ? Command::FAILURE : Command::SUCCESS,
      $tester->execute(['--schema-name' => 'test_chado'] + $arguments),
    );
    foreach ($names as $name) {
      $this->assertStringContainsString(
        sprintf('Populating "%s".', $name),
        $tester->getDisplay(),
      );
    }
    if ($invalidName) {
      $this->assertStringContainsString(
        'Materialized view "unknown_mview" does not exist.',
        $tester->getDisplay(),
      );
    }
    if ($timed) {
      $this->assertSame(
        count($names),
        substr_count($tester->getDisplay(), 'Elapsed time:'),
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

  /**
   * Tests the "tripal-chado:populate-mview" command with an unknown schema.
   *
   * @return void
   *   No return value.
   */
  public function testUnknownSchema(): void {
    [$command, $manager] = $this->createCommand(FALSE);
    $manager->expects($this->never())->method('loadByName');
    $this->assertResult(
      $command,
      ['--schema-name' => 'test_chado', '--list' => TRUE],
      Command::FAILURE,
      'Chado schema "test_chado" does not exist.',
    );
  }

  /**
   * Tests the "tripal-chado:populate-mview" command with no views.
   *
   * @return void
   *   No return value.
   */
  public function testNoMaterializedViews(): void {
    [$command, $manager] = $this->createCommand(TRUE, []);
    $manager->expects($this->never())->method('loadByName');
    $this->assertResult(
      $command,
      ['--schema-name' => 'test_chado', '--list' => TRUE],
      Command::FAILURE,
      'No materialized views exist in schema "test_chado".',
    );
  }

  /**
   * Tests the "tripal-chado:populate-mview" command with --list.
   *
   * @return void
   *   No return value.
   */
  public function testList(): void {
    [$command, $manager] = $this->createCommand(TRUE, [
      'first_mview',
      'second_mview',
    ]);
    $manager->expects($this->never())->method('loadByName');
    $tester = new CommandTester($command);
    $this->assertSame(Command::SUCCESS, $tester->execute([
      '--schema-name' => 'test_chado',
      '--list' => TRUE,
    ]));
    $this->assertStringContainsString('first_mview', $tester->getDisplay());
    $this->assertStringContainsString('second_mview', $tester->getDisplay());
  }

  /**
   * Tests the "tripal-chado:populate-mview" command with an unknown view.
   *
   * @return void
   *   No return value.
   */
  public function testUnknownView(): void {
    [$command, $manager] = $this->createCommand(TRUE, ['first_mview']);
    $manager->expects($this->never())->method('loadByName');
    $this->assertResult(
      $command,
      ['--schema-name' => 'test_chado', 'view' => 'missing_mview'],
      Command::FAILURE,
      'Materialized view "missing_mview" does not exist.',
    );
  }

  /**
   * Tests the "tripal-chado:populate-mview" command skips empty names.
   *
   * @return void
   *   No return value.
   */
  public function testEmptyViewNames(): void {
    [$command, $manager] = $this->createCommand(TRUE, ['first_mview']);
    $manager->expects($this->never())->method('loadByName');
    $this->assertResult(
      $command,
      ['--schema-name' => 'test_chado', 'view' => ' , , '],
      Command::SUCCESS,
      '',
    );
  }

  /**
   * Tests the "tripal-chado:populate-mview" command with named views.
   *
   * @return void
   *   No return value.
   */
  public function testPopulateNamedViews(): void {
    $this->assertPopulates([
      'view' => ' first_mview, ,second_mview ',
    ], ['first_mview', 'second_mview']);
  }

  /**
   * Tests the "tripal-chado:populate-mview" command with --all and --time.
   *
   * @return void
   *   No return value.
   */
  public function testPopulateAllWithTime(): void {
    $this->assertPopulates([
      '--all' => TRUE,
      '--time' => TRUE,
    ], ['first_mview', 'second_mview'], TRUE);
  }

  /**
   * Tests the "tripal-chado:populate-mview" command with mixed names.
   *
   * @return void
   *   No return value.
   */
  public function testPopulateMixedNames(): void {
    $this->assertPopulates([
      'view' => 'first_mview,unknown_mview,second_mview',
    ], ['first_mview', 'second_mview'], FALSE, TRUE);
  }

}

/**
 * Provides a mockable materialized view for command tests.
 */
class PopulateMviewTestStub {

  /**
   * Simulates population of a materialized view.
   *
   * @return void
   *   No return value.
   */
  public function populate(): void {}

}
