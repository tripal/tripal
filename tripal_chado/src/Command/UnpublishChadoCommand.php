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
 * Provides a dr command to unpublish Tripal content.
 */
#[AsCommand(
  name: 'tripal-chado:unpublish',
  description: 'Unpublish Tripal content without modifying Chado records.',
  aliases: ['trp-chado-unpublish'],
)]
class UnpublishChadoCommand extends ChadoCommandBase {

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
    $this->addOption('all', NULL, InputOption::VALUE_NONE, 'Unpublish all records, not just orphans.');
    $this->addOption('records', NULL, InputOption::VALUE_REQUIRED, 'Comma-separated Chado record IDs.');
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-chado-unpublish contact
    Unpublishes orphaned contact content.

  dr trp-chado-unpublish organism --all --schema-name=teacup
    Unpublishes all organism content based on teacup.organism.
HELP);
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = $this->io($input, $output);
    $schema = $this->schema($input);
    if ($schema === '') {
      $io->error('No Chado schema was provided or configured.');
      return self::INVALID;
    }
    $records = (string) ($input->getOption('records') ?? '');
    if ($records !== '' && preg_match('/[^0-9,\s]/', $records)) {
      $io->error('Records must be comma-separated integer IDs.');
      return self::INVALID;
    }
    $recordIds = $records === '' ? NULL : array_values(array_filter(array_map('trim', explode(',', $records)), 'strlen'));
    $datastore = (string) $input->getOption('datastore');
    $options = [
      'schema_name' => $schema,
      'orphaned' => !((bool) $input->getOption('all') || $records !== ''),
      'record_ids' => $recordIds,
      'unpublish' => TRUE,
      'bundle' => (string) $input->getArgument('bundle'),
      'datastore' => $datastore,
      'job' => NULL,
    ];
    $this->publishManager->createInstance($datastore)->publish($options);
    $io->success('Unpublish operation submitted.');
    return self::SUCCESS;
  }

}
