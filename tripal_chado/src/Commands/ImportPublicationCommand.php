<?php

declare(strict_types=1);

namespace Drupal\tripal_chado\Command;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\tripal\TripalImporter\PluginManagers\TripalImporterManager;
use Drupal\tripal\TripalPubLibrary\PluginManagers\TripalPubLibraryManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
  name: 'tripal-chado:import-pub',
  description: 'Import publications by saved query name, query ID, or PMID.',
  aliases: ['trp-import-pub'],
)]
class ImportPublicationCommand extends Command {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TripalImporterManager $importerManager,
    private readonly TripalPubLibraryManager $pubLibraryManager,
  ) {
    parent::__construct();
  }

  protected function configure(): void {
    $this->addOption('username', NULL, InputOption::VALUE_REQUIRED, 'Drupal username associated with the import.');
    $this->addOption('name', NULL, InputOption::VALUE_REQUIRED, 'Saved publication search query name.');
    $this->addOption('id', NULL, InputOption::VALUE_REQUIRED, 'Comma-separated saved search query IDs.');
    $this->addOption('pmid', NULL, InputOption::VALUE_REQUIRED, 'Comma-separated PubMed IDs.');
    $this->addOption('schema-name', NULL, InputOption::VALUE_REQUIRED, 'Chado schema.', 'chado');
    $this->addOption('api-key', NULL, InputOption::VALUE_REQUIRED, 'NCBI API key (PMID imports).');
    $this->addOption('create-contact', NULL, InputOption::VALUE_REQUIRED, 'Create author contacts for PMID imports (0 or 1).', '0');
    $this->setHelp(<<<'HELP'
Examples:
  dr trp-import-pub --name="Query Name" --username=USERNAME
    Imports publications using a saved search query name.

  dr trp-import-pub --id=1 --username=USERNAME
    Imports publications using search query ID 1.

  dr trp-import-pub --pmid=12345678 --username=USERNAME
    Imports the publication with PMID 12345678.

  dr trp-import-pub --pmid=12345678 --create-contact=1 --api-key=API_KEY --username=USERNAME
    Imports by PMID with author contacts; --api-key is accepted but not forwarded by the original implementation.
HELP);
  }

  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $name = (string) ($input->getOption('name') ?? '');
    $id = (string) ($input->getOption('id') ?? '');
    $pmid = (string) ($input->getOption('pmid') ?? '');
    $username = (string) ($input->getOption('username') ?? '');
    $schema = (string) $input->getOption('schema-name');
    $contact = (string) $input->getOption('create-contact');
    $api_key = (string) $input->getOption('api-key');
    if ($name === '' && $id === '' && $pmid === '') {
      $io->error('Provide --name, --id, or --pmid.');
      return self::INVALID;
    }
    if ($username === '') {
      $io->error('--username is required.');
      return self::INVALID;
    }
    if (!in_array($contact, ['0', '1'], TRUE)) {
      $io->error('--create-contact must be 0 or 1.');
      return self::INVALID;
    }
    $users = $this->entityTypeManager->getStorage('user')->loadByProperties(['name' => $username]);
    $user = $users ? reset($users) : FALSE;
    if (!$user || !(int) $user->id()) {
      $io->error(sprintf('User "%s" does not exist.', $username));
      return self::FAILURE;
    }
    $uid = (int) $user->id();
    $success = TRUE;
    if ($name !== '') {
      $queries = $this->pubLibraryManager->getSearchQueries();
      $ids = [];
      foreach ($queries ?: [] as $query) {
        if ($query->name == $name) {
          $ids[] = $query->pub_library_query_id;
        }
      }
      if (!$ids) {
        $io->error(sprintf('No publication search query matches "%s".', $name));
        $success = FALSE;
      }
      else {
        $success = $this->importByIds(implode(',', $ids), $schema, $uid, $io) && $success;
      }
    }
    if ($id !== '') {
      $success = $this->importByIds($id, $schema, $uid, $io) && $success;
    }
    if ($pmid !== '') {
      $success = $this->importByPmid($pmid, $schema, $uid, (string) ($input->getOption('api-key') ?? ''), (int) $contact, $io) && $success;
    }
    return $success ? self::SUCCESS : self::FAILURE;
  }

  private function importByIds(string $ids, string $schema, int $uid, SymfonyStyle $io): bool {
    $valid = [];
    foreach (explode(',', $ids) as $id) {
      $id = trim($id);
      if ($id === '') {
        continue;
      }
      if (!ctype_digit($id)) {
        $io->error(sprintf('Invalid query ID "%s".', $id));
        return FALSE;
      }
      $query = $this->pubLibraryManager->getSearchQuery($id);
      if (!$query || $query->disabled != 0) {
        $io->error(sprintf('Query "%s" is missing or disabled.', $id));
        return FALSE;
      }
      $valid[$id] = $query;
    }
    if (!$valid) {
      $io->error('No valid search queries were supplied.');
      return FALSE;
    }
    $importer = $this->importerManager->createInstance('pub_search_query_loader');
    foreach ($valid as $query) {
      $criteria = unserialize($query->criteria, ['allowed_classes' => FALSE]);
      $importer->setArguments(['run_args' => [
        'criteria' => $criteria,
        'schema_name' => $schema,
        'uid' => $uid,
        'return_citations' => TRUE,
      ]]);
      $this->listCitations($importer->run(), $io);
    }
    return TRUE;
  }

  private function importByPmid(string $pmids, string $schema, int $uid, string $apiKey, int $contact, SymfonyStyle $io): bool {
    $criteria = [];
    foreach (explode(',', $pmids) as $id) {
      $id = trim($id);
      if ($id === '') {
        continue;
      }
      if (!ctype_digit($id)) {
        $io->error(sprintf('Invalid PMID "%s".', $id));
        return FALSE;
      }
      $criteria[count($criteria) + 1] = [
        'search_terms' => $id,
        'scope' => 'id',
        'is_phrase' => 0,
        'operation' => $criteria ? 'OR' : '',
      ];
    }
    if (!$criteria) {
      $io->error('No valid PMID values were supplied.');
      return FALSE;
    }
    // @todo The original Drush implementation accepts --api-key but does not
    // forward it to the importer. Preserve that behavior until the importer
    // exposes a documented API-key argument.
    $importer = $this->importerManager->createInstance('pub_search_query_loader');
    $importer->setArguments(['run_args' => [
      'criteria' => [
        'plugin_id' => 'tripal_pub_library_PMID',
        'remote_db' => 'PMID',
        'num_criteria' => count($criteria),
        'count' => count($criteria),
        'page' => 0,
        'do_contact' => $contact,
        'disabled' => 0,
        'criteria' => $criteria,
      ],
      'schema_name' => $schema,
      'uid' => $uid,
      'return_citations' => TRUE,
    ]]);
    $this->listCitations($importer->run(), $io);
    return TRUE;
  }

  private function listCitations(array $citations, SymfonyStyle $io): void {
    if (count($citations) === 1) {
      $io->writeln('Imported: ' . $citations[0]);
    }
    elseif (count($citations) > 1) {
      $io->writeln(sprintf('Imported %d publications:', count($citations)));
      foreach ($citations as $index => $citation) {
        $io->writeln(sprintf('%d: %s', $index + 1, $citation));
      }
    }
  }

}
