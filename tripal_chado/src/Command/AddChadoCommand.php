<?php

declare(strict_types=1);

namespace Drupal\tripal_chado\Command;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\tripal_chado\Task\ChadoIntegrator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Provides a dr command to register a Chado schema with Tripal.
 */
#[AsCommand(
  name: 'tripal-chado:add_to_tripal',
  description: 'Register a Chado schema with Tripal.',
  aliases: ['trp-add-chado'],
)]
class AddChadoCommand extends ChadoCommandBase {

  public function __construct(
    ConfigFactoryInterface $configFactory,
    private readonly ChadoIntegrator $integrator,
  ) {
    parent::__construct($configFactory);
  }

  /**
   * Sets configuration for the command.
   */
  protected function configure(): void {
    $this->addOption('schema-name', NULL, InputOption::VALUE_REQUIRED, 'Schema to add.');
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-add-chado --schema-name=chado
    Adds the specified Chado schema to Tripal.
HELP);
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = $this->io($input, $output);
    $schema = $this->schema($input);
    if ($schema === '') {
      $io->error('No schema name was provided or configured.');
      return self::INVALID;
    }
    $this->integrator->setParameters(['input_schemas' => [$schema]]);
    if (!$this->integrator->performTask()) {
      $io->error(sprintf('Failed to add schema "%s" to Tripal.', $schema));
      return self::FAILURE;
    }
    $io->success(sprintf('Added schema "%s" to Tripal.', $schema));
    return self::SUCCESS;
  }

}
