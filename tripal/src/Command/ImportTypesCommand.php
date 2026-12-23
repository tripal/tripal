<?php

declare(strict_types=1);

namespace Drupal\tripal\Command;

use Drupal\tripal\Services\TripalEntityTypeCollection;
use Drupal\tripal\Services\TripalFieldCollection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Provides a dr command to import Tripal content types and fields.
 */
#[AsCommand(
  name: 'tripal:trp-import-types',
  description: 'Import Tripal content types and associated fields from a collection.',
  aliases: ['trp-import-types'],
)]
final class ImportTypesCommand extends Command {

  public function __construct(
    private readonly TripalEntityTypeCollection $entityTypeCollection,
    private readonly TripalFieldCollection $fieldCollection,
  ) {
    parent::__construct();
  }

  /**
   * Sets configuration for the command.
   */
  protected function configure(): void {
    $this->addOption('collection_id', NULL, InputOption::VALUE_REQUIRED, 'YAML collection ID for content types and fields.');
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-import-types --collection_id=genomic_chado
    Imports genomic Chado content types and associated fields.
HELP);
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $id = $input->getOption('collection_id');
    if (!is_string($id) || $id === '') {
      $io->error('The --collection_id option is required.');
      return self::INVALID;
    }
    $collections = $this->entityTypeCollection->getTypeCollections();
    if (!array_key_exists($id, $collections)) {
      $io->note('Available collection identifiers:');
      foreach ($collections as $key => $details) {
        $output->writeln(sprintf('  %s (%s)', $key, $details['description'] ?? ''));
      }
      $io->error(sprintf('Collection identifier "%s" is not valid.', $id));
      return self::INVALID;
    }
    $this->entityTypeCollection->install([$id]);
    $this->fieldCollection->install([$id]);
    $io->success(sprintf('Imported collection "%s".', $id));
    return self::SUCCESS;
  }

}
