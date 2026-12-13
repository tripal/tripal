<?php

declare(strict_types=1);

namespace Drupal\tripal_chado\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
  name: 'tripal-chado:setup-tests',
  description: 'Legacy no-op test preparation command.',
  aliases: ['trp-prep-tests'],
)]
class SetupTestsCommand extends Command {

  protected function configure(): void {
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-prep-tests
    Legacy command; no longer needed and does nothing.
HELP);
  }

  protected function execute(InputInterface $input, OutputInterface $output): int {
    $output->writeln('There is no longer any need to prepare the Chado test environment.');
    return self::SUCCESS;
  }

}
