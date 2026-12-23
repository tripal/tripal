<?php

declare(strict_types=1);

namespace Drupal\tripal\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Provides a dr command to resubmit and execute a Tripal job.
 */
#[AsCommand(
  name: 'tripal:trp-rerun-job',
  description: 'Resubmit and execute a Tripal job.',
  aliases: ['trp-rerun-job'],
)]
final class RerunJobCommand extends TripalJobCommandBase {

  /**
   * Sets configuration for the command.
   */
  protected function configure(): void {
    $this->configureJobOptions();
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-rerun-job --job_id=JOB_ID --username=USERNAME
    Resubmits a job and then executes it.
HELP);
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $args = $this->validateAndSwitch($input, $io, TRUE);
    if ($args === NULL) {
      return self::INVALID;
    }
    try {
      $newJobId = \tripal_rerun_job($args['job_id']);
      $output->writeln("\n" . date('Y-m-d H:i:s'));
      $output->writeln('Tripal Job Launcher' . ($args['parallel'] ? ' (in parallel)' : ''));
      $output->writeln("Running as user '" . $args['username'] . "'");
      $output->writeln('-------------------');
      \tripal_launch_job($args['parallel'], $newJobId, $args['max_jobs'], $args['single']);
      return self::SUCCESS;
    }
    finally {
      $this->accountSwitcher->switchBack();
    }
  }

}
