<?php

declare(strict_types=1);

namespace Drupal\tripal_chado\Command;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\tripal\TripalDBX\TripalDbx;
use Drupal\tripal_chado\Services\ChadoMviewsManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Provides a dr command to populate Chado materialized views.
 */
#[AsCommand(
  name: 'tripal-chado:populate-mview',
  description: 'Populate Chado materialized views.',
  aliases: ['trp-pop-mview'],
)]
class PopulateMviewCommand extends ChadoCommandBase {

  public function __construct(
    ConfigFactoryInterface $configFactory,
    private readonly TripalDbx $tripalDbx,
    private readonly ChadoMviewsManager $mviewManager,
  ) {
    parent::__construct($configFactory);
  }

  /**
   * Sets configuration for the command.
   */
  protected function configure(): void {
    $this->addArgument('view', InputArgument::OPTIONAL, 'Comma-separated materialized view names.');
    $this->addOption('schema-name', NULL, InputOption::VALUE_REQUIRED, 'Chado schema.');
    $this->addOption('all', NULL, InputOption::VALUE_NONE, 'Populate all materialized views.');
    $this->addOption('list', NULL, InputOption::VALUE_NONE, 'List available materialized views.');
    $this->addOption('time', NULL, InputOption::VALUE_NONE, 'Show elapsed time.');
    $this->setHelp(<<<'HELP'
Examples:
  dr tripal-chado:populate-mview db2cv_mview,cv_root_mview --schema-name=teacup
    Populates the named materialized views in the teacup schema.

  dr trp-pop-mview --all --time
    Populates all materialized views and shows elapsed time for each.

  dr trp-pop-mview --list
    Lists materialized views in the default Chado schema.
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
    $all = (bool) $input->getOption('all');
    $list = (bool) $input->getOption('list');
    $view = (string) ($input->getArgument('view') ?? '');
    if (!$all && !$list && $view === '') {
      $io->error('Provide a materialized view name or use --all or --list.');
      return self::INVALID;
    }
    $available = $this->mviewManager->getTables($schema);
    if (!$available) {
      $io->error(sprintf('No materialized views exist in schema "%s".', $schema));
      return self::FAILURE;
    }
    if ($list) {
      $io->listing(array_values($available));
      return self::SUCCESS;
    }
    $names = $all ? array_values($available) : explode(',', $view);
    $failed = FALSE;
    foreach ($names as $name) {
      $name = trim((string) $name);
      if ($name === '') {
        continue;
      }
      if (!in_array($name, $available, TRUE)) {
        $io->error(sprintf('Materialized view "%s" does not exist.', $name));
        $failed = TRUE;
        continue;
      }
      $io->note(sprintf('Populating "%s".', $name));
      $start = microtime(TRUE);
      $mview = $this->mviewManager->loadByName($name, $schema);
      $mview->populate();
      if ($input->getOption('time')) {
        $io->writeln(sprintf('Elapsed time: %.6f seconds.', microtime(TRUE) - $start));
      }
    }
    return $failed ? self::FAILURE : self::SUCCESS;
  }

}
