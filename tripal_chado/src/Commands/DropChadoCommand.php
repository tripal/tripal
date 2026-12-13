<?php

declare(strict_types=1);

namespace Drupal\tripal_chado\Command;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\tripal_chado\Task\ChadoRemover;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
  name: 'tripal-chado:drop-chado',
  description: 'Drop a Chado schema.',
  aliases: ['trp-drop-chado'],
)]
class DropChadoCommand extends ChadoCommandBase {

  public function __construct(ConfigFactoryInterface $configFactory, private readonly ChadoRemover $remover) {
    parent::__construct($configFactory);
  }

  protected function configure(): void {
    $this->addOption('schema-name', NULL, InputOption::VALUE_REQUIRED, 'Schema to drop.');
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-drop-chado --schema-name=teapot
    Removes the Chado schema named "teapot".
HELP);
  }

  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = $this->io($input, $output);
    $schema = $this->schema($input);
    if ($schema === '') {
      $io->error('No schema name was provided or configured.');
      return self::INVALID;
    }
    $this->remover->setParameters(['output_schemas' => [$schema]]);
    if (!$this->remover->performTask()) {
      $io->error(sprintf('Unable to drop Chado schema "%s".', $schema));
      return self::FAILURE;
    }
    $io->success(sprintf('Chado schema "%s" was dropped.', $schema));
    return self::SUCCESS;
  }

}
