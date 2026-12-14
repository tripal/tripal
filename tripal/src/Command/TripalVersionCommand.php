<?php

declare(strict_types=1);

namespace Drupal\tripal\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Provides a dr command to print the installed Tripal version.
 */
#[AsCommand(
  name: 'tripal:version',
  description: 'Print the installed Tripal version.',
  aliases: ['trp-version'],
)]
class TripalVersionCommand extends Command {

  /**
   * Sets configuration for the command.
   */
  protected function configure(): void {
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-version
    Returns the current Tripal version string.
HELP);
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $output->writeln(\tripal_version());
    return self::SUCCESS;
  }

}
