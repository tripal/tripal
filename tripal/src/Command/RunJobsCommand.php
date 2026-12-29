<?php

declare(strict_types=1);

namespace Drupal\tripal\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Provides a dr command to run one or more queued Tripal jobs.
 */
#[AsCommand(
  name: 'tripal:trp-run-jobs',
  description: 'Run one or more queued Tripal jobs.',
  aliases: ['trp-run-jobs'],
)]
class RunJobsCommand extends TripalJobCommandBase {

  /**
   * Sets configuration for the command.
   */
  protected function configure(): void {
    $this->configureJobOptions();
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-run-jobs --username=USERNAME
    Runs all waiting jobs as the specified user.
  dr trp-run-jobs --job_id=JOB_ID --username=USERNAME
    Runs the specified job as the specified user.
HELP);
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $args = $this->validateAndSwitch($input, $io, FALSE);
    if ($args === NULL) {
      return self::INVALID;
    }
    try {
      $output->writeln("\n" . date('Y-m-d H:i:s'));
      $output->writeln('Tripal Job Launcher' . ($args['parallel'] ? ' (in parallel)' : ''));
      if ($args['max_jobs'] !== -1) {
        $output->writeln('Maximum number of jobs is ' . $args['max_jobs']);
      }
      $output->writeln("Running as user '" . $args['username'] . "'");
      $output->writeln('-------------------');
      \tripal_launch_job($args['parallel'], $args['job_id'], $args['max_jobs'], $args['single']);
      return self::SUCCESS;
    }
    finally {
      $this->accountSwitcher->switchBack();
    }
  }

}
