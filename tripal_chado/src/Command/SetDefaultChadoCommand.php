<?php

declare(strict_types=1);

namespace Drupal\tripal_chado\Command;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\tripal\TripalDBX\TripalDbx;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Provides a dr command to set the default Chado schema.
 */
#[AsCommand(
  name: 'tripal-chado:set_default_schema',
  description: 'Set the default Chado schema.',
  aliases: ['trp-set-default'],
)]
class SetDefaultChadoCommand extends ChadoCommandBase {

  public function __construct(
    ConfigFactoryInterface $configFactory,
    private readonly TripalDbx $tripalDbx,
  ) {
    parent::__construct($configFactory);
  }

  /**
   * Sets configuration for the command.
   */
  protected function configure(): void {
    $this->addOption('schema-name', NULL, InputOption::VALUE_REQUIRED, 'Schema to set as default.');
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-set-default --schema-name=chado
    Sets the Chado schema "chado" as the Tripal default.
HELP);
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = $this->io($input, $output);
    $schema = $input->getOption('schema-name');
    if (!$schema) {
      $io->error('The --schema-name option is required.');
      return self::INVALID;
    }
    if (!$this->tripalDbx->schemaExists($schema)) {
      $io->error(sprintf('Schema "%s" does not exist.', $schema));
      return self::FAILURE;
    }
    $this->configFactory->getEditable('tripal_chado.settings')->set('default_schema', $schema)->save();
    $io->success(sprintf('Default Chado schema set to "%s".', $schema));
    return self::SUCCESS;
  }

}
