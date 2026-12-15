<?php

declare(strict_types=1);

namespace Drupal\Tests\tripal\Kernel\Command;

use Drupal\Tests\tripal\Kernel\TripalTestKernelBase;
use Drupal\Tests\tripal\Kernel\Services\TripalJob\FakeClasses\callableClassForTripalJobs;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\tripal\Command\ImportTypesCommand;
use Drupal\tripal\Command\RerunJobCommand;
use Drupal\tripal\Command\RunJobsCommand;
use Drupal\tripal\Command\SyncFieldSchemaCommand;
use Drupal\tripal\Command\TripalVersionCommand;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Exercises the migrated Tripal Symfony Console commands.
 */
#[Group('dr-command')]
#[RunTestsInSeparateProcesses]
class TripalCommandsTest extends TripalTestKernelBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'file',
    'tripal',
    'tripal_chado',
  ];

  /**
   * The name of the test user.
   *
   * @var string
   */
  protected string $username;

  /**
   * The ID of the test job.
   *
   * @var int
   */
  protected int $jobId;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installSchema('tripal', ['tripal_jobs']);
    $this->installConfig('system');

    // Prepare the test user.
    $user = $this->setUpCurrentUser();
    $this->username = $user->getAccountName();

    // Prepare a Tripal job.
    $this->jobId = (int) \Drupal::service('tripal.job')->create([
      'job_name' => 'Do-nothing job',
      'modulename' => 'tripal',
      'callback' => implode('::', [
        callableClassForTripalJobs::class,
        'myCallbackMethod',
      ]),
      'arguments' => [],
      'uid' => $user->id(),
    ]);
  }

  /**
   * Executes a command and returns its exit status and captured output.
   *
   * @param \Symfony\Component\Console\Command\Command $command
   *   The command to execute.
   * @param array $options
   *   Command arguments and options.
   *
   * @return array
   *   The exit status and captured output, in that order.
   */
  private function executeCommand(
    Command $command,
    array $options = [],
  ): array {
    $tester = new CommandTester($command);
    // Some Tripal job helpers still write directly to PHP output.
    ob_start();
    try {
      $status = $tester->execute($options);
    }
    finally {
      $directOutput = ob_get_clean();
    }
    return [$status, $tester->getDisplay() . $directOutput];
  }

  /**
   * Returns dependencies shared by the job commands.
   *
   * @return array
   *   The account switcher and entity type manager services.
   */
  private function jobDependencies(): array {
    return [
      $this->container->get('account_switcher'),
      $this->container->get('entity_type.manager'),
    ];
  }

  /**
   * Tests the "tripal:version" command.
   *
   * @return void
   *   No return value.
   */
  public function testVersion(): void {
    [$status, $output] = $this->executeCommand(new TripalVersionCommand());
    $this->assertSame(Command::SUCCESS, $status);
    $this->assertSame(tripal_version() . "\n", $output);
  }

  /**
   * Tests the "tripal:trp-run-jobs" command.
   *
   * @return void
   *   No return value.
   */
  public function testRunJobs(): void {
    $command = new RunJobsCommand(...$this->jobDependencies());

    [$status, $output] = $this->executeCommand($command);
    $this->assertSame(Command::INVALID, $status);
    $this->assertStringContainsString('The --username option is required.', $output, 'Need a user name to run a job');

    [$status, $output] = $this->executeCommand($command, [
      '--username' => 'fakeuser',
    ]);
    $this->assertSame(Command::INVALID, $status);
    $this->assertStringContainsString('does not specify a valid user', $output, 'Need a valid user name to run a job');

    [$status, $output] = $this->executeCommand($command, [
      '--username' => $this->username,
    ]);
    $this->assertSame(Command::SUCCESS, $status);
    $this->assertStringContainsString('Tripal Job Launcher', $output, 'All jobs launch with a valid user');

    [$status, $output] = $this->executeCommand($command, [
      '--username' => $this->username,
      '--max_jobs' => '2',
      '--parallel' => '1',
    ]);
    $this->assertSame(Command::SUCCESS, $status);
    $this->assertStringContainsString('Maximum number of jobs is 2', $output, 'max_jobs parameter should work');
    $this->assertStringContainsString('in parallel', $output, 'parallel parameter should work');

    [$status, $output] = $this->executeCommand($command, [
      '--username' => $this->username,
      '--job_id' => '123NotValidInt456',
    ]);
    $this->assertSame(Command::INVALID, $status);
    $this->assertStringContainsString('The --job_id option must be a positive integer.', $output, 'Invalid job ID generates an error');

    foreach ([
      '--parallel' => '2',
      '--single' => '2',
      '--max_jobs' => '0',
    ] as $option => $value) {
      [$status, $output] = $this->executeCommand($command, [
        '--username' => $this->username,
        $option => $value,
      ]);
      $this->assertSame(Command::INVALID, $status);
      $this->assertNotSame('', trim($output));
    }
  }

  /**
   * Tests the "tripal:trp-rerun-job" command.
   *
   * @return void
   *   No return value.
   */
  public function testRerunJob(): void {
    $command = new RerunJobCommand(...$this->jobDependencies());

    [$status, $output] = $this->executeCommand($command);
    $this->assertSame(Command::INVALID, $status);
    $this->assertStringContainsString('The --username option is required.', $output, 'Need a user name to rerun a job');

    [$status, $output] = $this->executeCommand($command, [
      '--username' => 'fakeuser',
    ]);
    $this->assertSame(Command::INVALID, $status);
    $this->assertStringContainsString('does not specify a valid user', $output, 'Need a valid user name to rerun a job');

    [$status, $output] = $this->executeCommand($command, [
      '--username' => $this->username,
    ]);
    $this->assertSame(Command::INVALID, $status);
    $this->assertStringContainsString('The --job_id option is required.', $output, 'Need a job_id to rerun a job');

    [$status, $output] = $this->executeCommand($command, [
      '--username' => $this->username,
      '--job_id' => '123NotValidInt456',
    ]);
    $this->assertSame(Command::INVALID, $status);
    $this->assertStringContainsString('The --job_id option must be a positive integer.', $output, 'Invalid job ID generates an error');

    // The underlying tripal_rerun_job() throws an exception for a missing job.
    $caught = FALSE;
    try {
      $this->executeCommand($command, [
        '--username' => $this->username,
        '--job_id' => '1000',
      ]);
    }
    catch (\Exception $e) {
      $caught = TRUE;
    }
    $this->assertTrue($caught, 'A nonexistent job_i must throw an exception.');

    [$status, $output] = $this->executeCommand($command, [
      '--username' => $this->username,
      '--job_id' => (string) $this->jobId,
    ]);
    $this->assertSame(Command::SUCCESS, $status);
    $this->assertStringContainsString('Tripal Job Launcher', $output, 'A valid job_id can be rerun');
  }

  /**
   * Tests the "tripal:trp-import-types" command.
   *
   * @return void
   *   No return value.
   */
  public function testImportTypes(): void {
    $command = new ImportTypesCommand(
      $this->container->get('tripal.tripalentitytype_collection'),
      $this->container->get('tripal.tripalfield_collection'),
    );
    [$status, $output] = $this->executeCommand($command);
    $this->assertSame(Command::INVALID, $status);
    $this->assertStringContainsString('The --collection_id option is required.', $output, 'Need to specify a collection to import');

    [$status, $output] = $this->executeCommand($command, [
      '--collection_id' => 'wxyz',
    ]);
    $this->assertSame(Command::INVALID, $status);
    $this->assertStringContainsString('Collection identifier "wxyz" is not valid.', $output, 'Need to specify a valid collection to import');
  }

  /**
   * Tests the "tripal:trp-sync-field-schema" command.
   *
   * @return void
   *   No return value.
   */
  public function testSyncFieldSchema(): void {
    $command = new SyncFieldSchemaCommand(
      $this->container->get('tripal.sync_tripal_field_storage'),
    );
    [$status, $output] = $this->executeCommand($command);
    $this->assertSame(Command::SUCCESS, $status);
    $this->assertStringContainsString('No discrepancies found.', $output, 'No discrepancies expected in the test environment');
  }

}
