<?php

declare(strict_types=1);

namespace Drupal\tripal_chado\Command;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\tripal\TripalImporter\PluginManagers\TripalImporterManager;
use Drupal\tripal\TripalPubLibrary\PluginManagers\TripalPubLibraryManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Provides a dr command to import publications.
 */
#[AsCommand(
  name: 'tripal-chado:import-pub',
  description: 'Import publications by saved query name, query ID, or PMID.',
  aliases: ['trp-import-pub'],
)]
class ImportPublicationCommand extends ChadoCommandBase {

  public function __construct(
    ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TripalImporterManager $importerManager,
    private readonly TripalPubLibraryManager $pubLibraryManager,
  ) {
    parent::__construct($configFactory);
  }

  /**
   * Sets configuration for the command.
   */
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
    Performs the search and imports publications from the search query with the name "Query Name".

  dr trp-import-pub --id=1 --username=USERNAME
    Performs the search and imports publications from the search query with the record ID of 1 in the tripal_pub_library_query table.

  dr trp-import-pub --pmid=12345678 --username=USERNAME
    Imports a single publication with PMID 12345678.

  dr trp-import-pub --pmid=12345678 --create-contact=1 --api-key=API_KEY --username=USERNAME
    Imports publication with contact creation and API key for faster processing.
HELP);
  }

  /**
   * Executes the command.
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = $this->io($input, $output);
    $name = (string) ($input->getOption('name') ?? '');
    $id = (string) ($input->getOption('id') ?? '');
    $pmid = (string) ($input->getOption('pmid') ?? '');
    $username = (string) ($input->getOption('username') ?? '');
    $chado_schema_name = (string) $input->getOption('schema-name');
    $create_contact = $input->getOption('create-contact') ?? 0;
    $api_key = (string) $input->getOption('api-key');
    if ($name === '' && $id === '' && $pmid === '') {
      $io->error('Provide --name, --id, or --pmid.');
      return self::INVALID;
    }
    if ($username === '') {
      $io->error('--username is required.');
      return self::INVALID;
    }
    if (!in_array($create_contact, ['0', '1'], TRUE)) {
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
        $success = $this->importByIds(implode(',', $ids), $chado_schema_name, $uid, $io) && $success;
      }
    }
    if ($id !== '') {
      $success = $this->importByIds($id, $chado_schema_name, $uid, $io) && $success;
    }
    if ($pmid !== '') {
      $success = $this->importByPmid($pmid, $chado_schema_name, $uid, $api_key, (int) $create_contact, $io) && $success;
    }
    return $success ? self::SUCCESS : self::FAILURE;
  }

  /**
   * Import publications into chado by pub search query ID.
   *
   * @param string $ids
   *   Primary key (int) of the query in the tripal_pub_library_query table.
   *   Multiple id values can be specified if comma-delimited.
   * @param string $chado_schema_name
   *   The name of the chado schema to use (defaults to "chado").
   * @param int $uid
   *   The ID of the user for whom the import is associated.
   * @param SymfonyStyle $io
   *   A SymfonyStyle IO object for output messages.
   *
   * @return bool
   *   TRUE for success, FALSE if any errors occurred.
   */
  protected function importByIds(string $ids, string $chado_schema_name, int $uid, SymfonyStyle $io): bool {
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
      $query = $this->pubLibraryManager->getSearchQuery((int) $id);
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
        'schema_name' => $chado_schema_name,
        'uid' => $uid,
        'return_citations' => TRUE,
      ]]);
      $this->listCitations($importer->run(), $io);
    }
    return TRUE;
  }

  /**
   * Import publication(s) into chado by pubmed ID.
   *
   * @param string $pmids
   *   The PubMed ID of one or more publications to import.
   *   Multiple id values can be specified if comma-delimited.
   * @param string $chado_schema_name
   *   The name of the chado schema to use (defaults to "chado").
   * @param int $uid
   *   The ID of the user for whom the import is associated.
   * @param string $api_key
   *   Optional NCBI API key for faster requests.
   * @param int $create_contact
   *   Set to 1 to create contact records for authors (default: 0).
   * @param SymfonyStyle $io
   *   A SymfonyStyle IO object for output messages.
   *
   * @return bool
   *   TRUE for success, FALSE if any errors occurred.
   */
  protected function importByPmid(string $pmids, string $chado_schema_name, int $uid, string $api_key, int $create_contact, SymfonyStyle $io): bool {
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
        'do_contact' => $create_contact,
        'disabled' => 0,
        'criteria' => $criteria,
      ],
      'schema_name' => $chado_schema_name,
      'uid' => $uid,
      'return_citations' => TRUE,
    ]]);
    $this->listCitations($importer->run(), $io);
    return TRUE;
  }

  /**
   * Display citations of imported publications.
   *
   * For quotation marks use guillemets «» because standard quotes ' or " get
   * converted by t() to HTML entities &#039; or &quot;.
   *
   * @param array $citations
   *   Citations of imported publications, could be an empty array.
   * @param SymfonyStyle $io
   *   A SymfonyStyle IO object for output messages.
   *
   * @return void
   *   No return value, output is to screen.
   */
  protected function listCitations(array $citations, SymfonyStyle $io): void {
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
