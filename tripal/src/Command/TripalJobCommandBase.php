<?php

declare(strict_types=1);

namespace Drupal\tripal\Command;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountSwitcherInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * A base class for dr commands working with Tripal jobs.
 */
abstract class TripalJobCommandBase extends Command {

  public function __construct(
    protected readonly AccountSwitcherInterface $accountSwitcher,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct();
  }

  /**
   * Provides the command options.
   */
  protected function configureJobOptions(): void {
    $this->addOption('username', NULL, InputOption::VALUE_REQUIRED, 'Drupal username associated with the job.');
    $this->addOption('job_id', NULL, InputOption::VALUE_REQUIRED, 'Positive numeric job ID.');
    $this->addOption('parallel', NULL, InputOption::VALUE_REQUIRED, 'Allow concurrent execution (0 or 1).', '0');
    $this->addOption('max_jobs', NULL, InputOption::VALUE_REQUIRED, 'Maximum concurrent jobs (-1 means unlimited).', '-1');
    $this->addOption('single', NULL, InputOption::VALUE_REQUIRED, 'Run a single job (0 or 1).', '0');
  }

  /**
   * Helper function to validate user and switch to that user.
   */
  protected function validateAndSwitch(InputInterface $input, SymfonyStyle $io, bool $requiredJobId): ?array {
    $username = $input->getOption('username');
    if (!is_string($username) || $username === '') {
      $io->error('The --username option is required.');
      return NULL;
    }
    $users = $this->entityTypeManager->getStorage('user')->loadByProperties(['name' => $username]);
    $user = $users ? reset($users) : FALSE;
    if (!$user) {
      $io->error('The --username option does not specify a valid user.');
      return NULL;
    }
    $jobId = $input->getOption('job_id');
    if (($jobId === NULL || $jobId === '') && $requiredJobId) {
      $io->error('The --job_id option is required.');
      return NULL;
    }
    if ($jobId !== NULL && $jobId !== '' && (!ctype_digit((string) $jobId) || (int) $jobId < 1)) {
      $io->error('The --job_id option must be a positive integer.');
      return NULL;
    }
    foreach (['parallel', 'single'] as $key) {
      if (!in_array((string) $input->getOption($key), ['0', '1'], TRUE)) {
        $io->error("--$key must be 0 or 1.");
        return NULL;
      }
    }
    $maxJobs = (string) $input->getOption('max_jobs');
    if ($maxJobs !== '-1' && (!ctype_digit($maxJobs) || (int) $maxJobs < 1)) {
      $io->error('--max_jobs must be -1 or a positive integer.');
      return NULL;
    }
    $this->accountSwitcher->switchTo($user);
    return [
      'username' => $username,
      'job_id' => $jobId === NULL || $jobId === '' ? NULL : (int) $jobId,
      'parallel' => (int) $input->getOption('parallel'),
      'max_jobs' => (int) $maxJobs,
      'single' => (int) $input->getOption('single'),
    ];
  }

}
