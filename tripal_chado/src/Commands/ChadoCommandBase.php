<?php

declare(strict_types=1);

namespace Drupal\tripal_chado\Command;

use Drupal\Core\Config\ConfigFactoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

abstract class ChadoCommandBase extends Command {

  public function __construct(protected readonly ConfigFactoryInterface $configFactory) {
    parent::__construct();
  }

  protected function schema(InputInterface $input): string {
    $value = $input->getOption('schema-name');
    return $value !== NULL && $value !== '' ? (string) $value : (string) $this->configFactory->get('tripal_chado.settings')->get('default_schema');
  }

  protected function io(InputInterface $input, OutputInterface $output): SymfonyStyle {
    return new SymfonyStyle($input, $output);
  }

}
