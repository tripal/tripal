<?php

declare(strict_types=1);

namespace Drupal\tripal\Command;

use Drupal\tripal\Services\SyncTripalFieldStorage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Provides a dr command to resolve Tripal field definition problems.
 */
#[AsCommand(
  name: 'tripal:trp-sync-field-schema',
  description: 'Resolve differences between Tripal field definitions and Drupal storage tables.',
)]
class SyncFieldSchemaCommand extends Command {

  public function __construct(private readonly SyncTripalFieldStorage $syncFieldStorage) {
    parent::__construct();
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $output->writeln('Checking Tripal entity field schema definitions against Drupal tables.');
    $columnsAdded = $this->syncFieldStorage->resolveDifferences();
    foreach ($columnsAdded as $fieldName => $differences) {
      $output->writeln(sprintf('%s needed %d difference(s) fixed.', $fieldName, count($differences)));
    }
    $fieldsUpdated = count($columnsAdded);
    $columnCount = array_sum(array_map('count', $columnsAdded));
    $output->writeln($fieldsUpdated > 0
      ? sprintf('Added %d columns across %d fields.', $columnCount, $fieldsUpdated)
      : 'No discrepancies found.');
    return self::SUCCESS;
  }

}
