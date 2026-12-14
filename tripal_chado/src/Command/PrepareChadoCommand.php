<?php

declare(strict_types=1);

namespace Drupal\tripal_chado\Command;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\tripal_chado\Task\ChadoPreparer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Provides a dr command to prepare Chado for Tripal.
 */
#[AsCommand(
  name: 'tripal-chado:prepare',
  description: 'Prepare Chado for Tripal.',
  aliases: ['trp-prep-chado'],
)]
class PrepareChadoCommand extends ChadoCommandBase {

  public function __construct(
    ConfigFactoryInterface $configFactory,
    private readonly ChadoPreparer $preparer,
  ) {
    parent::__construct($configFactory);
  }

  /**
   * Sets configuration for the command.
   */
  protected function configure(): void {
    $this->addOption('schema-name', NULL, InputOption::VALUE_REQUIRED, 'Schema to prepare.');
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-prep-chado --schema-name=chado
    Prepares Tripal Chado and sets "chado" as the default Chado instance.
HELP);
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = $this->io($input, $output);
    $schema = $this->schema($input);
    if ($schema === '') {
      $io->error('No Chado schema name was provided or configured.');
      return self::INVALID;
    }
    $io->note(sprintf('Preparing Drupal (public) and Chado (%s).', $schema));
    $this->preparer->setParameters(['output_schemas' => [$schema]]);
    if (!$this->preparer->performTask()) {
      $io->error(sprintf('Unable to prepare Chado schema "%s".', $schema));
      return self::FAILURE;
    }
    $io->success('Preparation complete.');
    return self::SUCCESS;
  }

}
