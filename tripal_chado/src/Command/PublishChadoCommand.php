<?php

declare(strict_types=1);

namespace Drupal\tripal_chado\Command;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\tripal\TripalBackendPublish\PluginManager\TripalBackendPublishManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Provides a dr command to publish Chado records as Tripal content.
 */
#[AsCommand(
  name: 'tripal-chado:publish',
  description: 'Publish Chado records as Tripal content.',
  aliases: ['trp-chado-publish'],
)]
class PublishChadoCommand extends ChadoCommandBase {

  public function __construct(
    ConfigFactoryInterface $configFactory,
    private readonly TripalBackendPublishManager $publishManager,
  ) {
    parent::__construct($configFactory);
  }

  /**
   * Sets configuration for the command.
   */
  protected function configure(): void {
    $this->addArgument('bundle', InputArgument::REQUIRED, 'Tripal content type ID.');
    $this->addOption('schema-name', NULL, InputOption::VALUE_REQUIRED, 'Chado schema.');
    $this->addOption('datastore', NULL, InputOption::VALUE_REQUIRED, 'Datastore plugin ID.', 'chado_storage');
    $this->addOption('migration-file', NULL, InputOption::VALUE_REQUIRED, 'Tripal 3 entity ID mapping file.');
    $this->addOption('lenient-migration', NULL, InputOption::VALUE_NONE, 'Allow content not published in Tripal 3.');
    $this->addOption('batch-size', NULL, InputOption::VALUE_REQUIRED, 'Publishing batch size.', '1000');
    $this->addOption('records', NULL, InputOption::VALUE_REQUIRED, 'Comma-separated Chado record IDs.');
    $this->addOption('republish', NULL, InputOption::VALUE_NONE, 'Republish existing content.');
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-chado-publish organism
    Publishes organism content using records in the default Chado schema.

  dr trp-chado-publish organism --schema-name=teacup
    Publishes organism content using records from teacup.organism.

  dr trp-chado-publish organism --migration-file=tripal3_entity_mapping.tsv --lenient-migration --batch-size=500
    Publishes migrated Tripal 3 organism content with a reduced batch size.
HELP);
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = $this->io($input, $output);
    $schema = $this->schema($input);
    $datastore = (string) $input->getOption('datastore');
    $migrationFile = (string) ($input->getOption('migration-file') ?? '');
    $republish = (bool) $input->getOption('republish');
    $records = (string) ($input->getOption('records') ?? '');
    $batchSize = (string) $input->getOption('batch-size');

    if ($schema === '') {
      $io->error('No Chado schema was provided or configured.');
      return self::INVALID;
    }
    if ($migrationFile !== '' && !is_file($migrationFile)) {
      $io->error(sprintf('Migration file "%s" does not exist.', $migrationFile));
      return self::INVALID;
    }
    if ($migrationFile !== '' && $republish) {
      $io->error('--republish and --migration-file cannot be combined.');
      return self::INVALID;
    }
    if ($records !== '' && preg_match('/[^0-9,\s]/', $records)) {
      $io->error('Records must be comma-separated integer IDs.');
      return self::INVALID;
    }
    if (!ctype_digit($batchSize) || (int) $batchSize < 1) {
      $io->error('--batch-size must be a positive integer.');
      return self::INVALID;
    }
    $recordIds = $records === '' ? NULL : array_values(array_filter(array_map('trim', explode(',', $records)), 'strlen'));
    $options = [
      'schema_name' => $schema,
      'batch_size' => $batchSize,
      'record_ids' => $recordIds,
      'republish' => $republish,
      'migration_file' => $migrationFile,
      'lenient_migration' => (bool) $input->getOption('lenient-migration'),
      'bundle' => (string) $input->getArgument('bundle'),
      'datastore' => $datastore,
      'job' => NULL,
    ];
    $this->publishManager->createInstance($datastore)->publish($options);
    $io->success('Publish operation submitted.');
    return self::SUCCESS;
  }

}
