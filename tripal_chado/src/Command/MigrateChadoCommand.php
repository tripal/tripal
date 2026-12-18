<?php

declare(strict_types=1);

namespace Drupal\tripal_chado\Command;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\tripal\TripalDBX\TripalDbx;
use Drupal\tripal_chado\Task\ChadoApplyMigrations;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Provides a dr command to apply pending Chado migrations.
 */
#[AsCommand(
  name: 'tripal-chado:migrate-chado',
  description: 'Apply pending Chado migrations.',
  aliases: ['trp-migrate-chado'],
)]
class MigrateChadoCommand extends ChadoCommandBase {

  public function __construct(
    ConfigFactoryInterface $configFactory,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TripalDbx $tripalDbx,
    private readonly ChadoApplyMigrations $migrator,
  ) {
    parent::__construct($configFactory);
  }

  /**
   * Sets configuration for the command.
   */
  protected function configure(): void {
    $this->addOption('schema-name', NULL, InputOption::VALUE_REQUIRED, 'Schema to migrate.');
    $this->addOption('list', NULL, InputOption::VALUE_NONE, 'List migrations without applying them.');
    $this->addOption('yes', 'y', InputOption::VALUE_NONE, 'Apply migrations without confirmation.');
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-migrate-chado --schema-name=teapot
    Applies all pending migrations to a schema named "teapot".
HELP);
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = $this->io($input, $output);
    $schema = $this->schema($input);
    if ($schema === '' || !$this->tripalDbx->schemaExists($schema)) {
      $io->error(sprintf('Chado schema "%s" does not exist.', $schema));
      return self::FAILURE;
    }
    $this->migrator->setParameters(['input_schemas' => [$schema]]);
    $this->migrator->lookupInstallID();
    $migrations = $this->migrator->checkMigrationStatus();
    $rows = [];
    $pending = 0;
    foreach ($migrations as $migration) {
      $rows[] = [
        $migration->version,
        $migration->description,
        $migration->applied_on ? $this->dateFormatter->format($migration->applied_on, 'html_date') : '',
        $migration->status,
      ];
      if ($migration->status !== 'Successful') {
        $pending++;
      }
    }
    $io->table(['Chado Version', 'Description', 'Applied On', 'Status'], $rows);
    if ($input->getOption('list')) {
      return self::SUCCESS;
    }
    if (!$pending) {
      $io->success('No migrations pending.');
      return self::SUCCESS;
    }
    if (!$input->getOption('yes') && !$io->confirm(sprintf('Apply %d pending migrations?', $pending), TRUE)) {
      $io->note('Migration cancelled.');
      return self::SUCCESS;
    }
    if (!$this->migrator->performTask()) {
      $io->error('Chado migration failed.');
      return self::FAILURE;
    }
    $io->success('Chado migrations completed.');
    return self::SUCCESS;
  }

}
