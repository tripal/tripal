<?php

declare(strict_types=1);

namespace Drupal\tripal_chado\Command;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\tripal_chado\Task\ChadoInstaller;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Provides a dr command to install a Chado schema.
 */
#[AsCommand(
  name: 'tripal-chado:install-chado',
  description: 'Install a Chado schema.',
  aliases: ['trp-install-chado'],
)]
class InstallChadoCommand extends ChadoCommandBase {

  public function __construct(
    ConfigFactoryInterface $configFactory,
    private readonly ChadoInstaller $installer,
  ) {
    parent::__construct($configFactory);
  }

  /**
   * Sets configuration for the command.
   */
  protected function configure(): void {
    $this->addOption('schema-name', NULL, InputOption::VALUE_REQUIRED, 'Schema to install.');
    $this->addOption('chado-version', NULL, InputOption::VALUE_REQUIRED, 'Chado version (currently 1.3).');
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-install-chado --schema-name=teapot --chado-version=1.3
    Installs Chado 1.3 in a schema named "teapot".
HELP);
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = $this->io($input, $output);
    $schema = $this->schema($input);
    $version = $input->getOption('chado-version') ?? '1.3';
    if ($schema === '') {
      $io->error('No Chado schema name was provided or configured.');
      return self::INVALID;
    }
    if ((string) $version !== '1.3') {
      $io->error('Only Chado version 1.3 is supported.');
      return self::INVALID;
    }
    $io->note(sprintf('Installing Chado version %s in schema "%s".', $version, $schema));
    $this->installer->setParameters(['output_schemas' => [$schema], 'version' => $version]);
    if (!$this->installer->performTask()) {
      $io->error(sprintf('Unable to install Chado in schema "%s".', $schema));
      return self::FAILURE;
    }
    $io->success('Chado was successfully installed.');
    return self::SUCCESS;
  }

}
