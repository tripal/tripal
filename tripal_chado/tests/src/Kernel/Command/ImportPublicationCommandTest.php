<?php

declare(strict_types=1);

namespace Drupal\Tests\tripal_chado\Kernel\Command;

use Drupal\Tests\tripal_chado\Kernel\ChadoTestKernelBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\tripal\TripalImporter\PluginManagers\TripalImporterManager;
use Drupal\tripal\TripalPubLibrary\PluginManagers\TripalPubLibraryManager;
use Drupal\tripal_chado\Command\ImportPublicationCommand;
use Drupal\tripal_chado\Plugin\TripalImporter\PubSearchQueryImporter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests the migrated publication-import command.
 */
#[Group('dr-command')]
#[RunTestsInSeparateProcesses]
class ImportPublicationCommandTest extends ChadoTestKernelBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   *
   * @var array
   */
  protected static $modules = [
    'system',
    'user',
    'file',
    'tripal',
    'tripal_chado',
  ];

  /**
   * The test username.
   *
   * @var string
   */
  protected string $username;

  /**
   * The test user ID.
   *
   * @var int
   */
  protected int $uid;

  /**
   * {@inheritdoc}
   *
   * @return void
   *   No return value.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $user = $this->setUpCurrentUser();
    $this->username = $user->getAccountName();
    $this->uid = (int) $user->id();
  }

  /**
   * Creates the command with optional mocked publication managers.
   *
   * @param TripalImporterManager|null $importers
   *   The importer manager, or NULL to create a mock.
   * @param TripalPubLibraryManager|null $library
   *   The publication library manager, or NULL to create a mock.
   *
   * @return \Drupal\tripal_chado\Command\ImportPublicationCommand
   *   The command to execute.
   */
  private function createCommand(
    ?TripalImporterManager $importers = NULL,
    ?TripalPubLibraryManager $library = NULL,
  ): ImportPublicationCommand {
    return new ImportPublicationCommand(
      $this->container->get('config.factory'),
      $this->container->get('entity_type.manager'),
      $importers ?? $this->createMock(TripalImporterManager::class),
      $library ?? $this->createMock(TripalPubLibraryManager::class),
    );
  }

  /**
   * Checks a "tripal-chado:import-pub" command result.
   *
   * @param array $options
   *   Command options.
   * @param int $status
   *   Expected exit status.
   * @param string $message
   *   Expected output text.
   * @param \Drupal\tripal_chado\Command\ImportPublicationCommand|null $command
   *   Command instance, or NULL for a default mock.
   *
   * @return void
   *   No return value.
   */
  private function assertResult(
    array $options,
    int $status,
    string $message,
    ?ImportPublicationCommand $command = NULL,
  ): void {
    $tester = new CommandTester($command ?? $this->createCommand());
    $this->assertSame($status, $tester->execute($options));
    $this->assertStringContainsString($message, $tester->getDisplay());
  }

  /**
   * Tests the "tripal-chado:import-pub" command's required options.
   *
   * @return void
   *   No return value.
   */
  public function testRequiredOptions(): void {
    $this->assertResult(
      [],
      Command::INVALID,
      'Provide --name, --id, or --pmid.',
    );
    $this->assertResult(
      ['--pmid' => '123'],
      Command::INVALID,
      '--username is required.',
    );
    $this->assertResult([
      '--pmid' => '123',
      '--username' => $this->username,
      '--create-contact' => '2',
    ], Command::INVALID, '--create-contact must be 0 or 1.');
  }

  /**
   * Tests the "tripal-chado:import-pub" command with an unknown user.
   *
   * @return void
   *   No return value.
   */
  public function testUnknownUser(): void {
    $this->assertResult([
      '--pmid' => '123',
      '--username' => 'nonexistent_tripal_user',
    ], Command::FAILURE, 'User "nonexistent_tripal_user" does not exist.');
  }

  /**
   * Tests the "tripal-chado:import-pub" command with an unknown query name.
   *
   * @return void
   *   No return value.
   */
  public function testUnknownQueryName(): void {
    $library = $this->createMock(TripalPubLibraryManager::class);
    $library->expects($this->once())
      ->method('getSearchQueries')
      ->willReturn([]);
    $this->assertResult([
      '--name' => 'missing_query',
      '--username' => $this->username,
    ], Command::FAILURE, 'No publication search query matches "missing_query".',
      $this->createCommand(NULL, $library));
  }

  /**
   * Tests the "tripal-chado:import-pub" command with an invalid query ID.
   *
   * @return void
   *   No return value.
   */
  public function testInvalidQueryId(): void {
    $this->assertResult([
      '--id' => 'bad,12',
      '--username' => $this->username,
    ], Command::FAILURE, 'Invalid query ID "bad".');
  }

  /**
   * Tests the "tripal-chado:import-pub" command with no valid query IDs.
   *
   * In this case, there is a non-empty string for --id, but it contains
   * no valid IDs.
   *
   * @return void
   *   No return value.
   */
  public function testEmptyQueryIds(): void {
    $library = $this->createMock(TripalPubLibraryManager::class);

    // Empty query IDs should never trigger a database lookup.
    $library->expects($this->never())
      ->method('getSearchQuery');

    $importers = $this->createMock(TripalImporterManager::class);

    // No importer should be created.
    $importers->expects($this->never())
      ->method('createInstance');

    $this->assertResult(
      [
        '--id' => ' , , ',
        '--username' => $this->username,
      ],
      Command::FAILURE,
      'No valid search queries were supplied.',
      $this->createCommand($importers, $library),
    );
  }

  /**
   * Tests the "tripal-chado:import-pub" command with an invalid PMID.
   *
   * @return void
   *   No return value.
   */
  public function testInvalidPmid(): void {
    $this->assertResult([
      '--pmid' => '12,bad',
      '--username' => $this->username,
    ], Command::FAILURE, 'Invalid PMID "bad".');
  }

  /**
   * Tests the "tripal-chado:import-pub" command with no valid PMIDs.
   *
   * @return void
   *   No return value.
   */
  public function testEmptyPmids(): void {
    $this->assertResult([
      '--pmid' => ' , , ',
      '--username' => $this->username,
    ], Command::FAILURE, 'No valid PMID values were supplied.');
  }

  /**
   * Tests the "tripal-chado:import-pub" command with missing saved queries.
   *
   * @return void
   *   No return value.
   */
  public function testMissingSavedQuery(): void {
    $library = $this->createMock(TripalPubLibraryManager::class);
    $library->expects($this->once())
      ->method('getSearchQuery')
      ->with(42)
      ->willReturn(NULL);
    $this->assertResult([
      '--id' => '42',
      '--username' => $this->username,
    ], Command::FAILURE, 'Query "42" is missing or disabled.',
      $this->createCommand(NULL, $library));
  }

  /**
   * Tests the "tripal-chado:import-pub" command's PMID importer arguments.
   *
   * @return void
   *   No return value.
   */
  public function testImportPmids(): void {
    $importer = $this->createMock(PubSearchQueryImporter::class);
    $importer->expects($this->once())
      ->method('setArguments')
      ->with(['run_args' => [
        'criteria' => [
          'plugin_id' => 'tripal_pub_library_PMID',
          'remote_db' => 'PMID',
          'num_criteria' => 2,
          'count' => 2,
          'page' => 0,
          'do_contact' => 1,
          'disabled' => 0,
          'criteria' => [
            1 => [
              'search_terms' => '123',
              'scope' => 'id',
              'is_phrase' => 0,
              'operation' => '',
            ],
            2 => [
              'search_terms' => '456',
              'scope' => 'id',
              'is_phrase' => 0,
              'operation' => 'OR',
            ],
          ],
        ],
        'schema_name' => 'test_chado',
        'uid' => $this->uid,
        'return_citations' => TRUE,
      ]]);
    $importer->expects($this->once())
      ->method('run')
      ->willReturn(['Citation A', 'Citation B']);
    $importers = $this->createMock(TripalImporterManager::class);
    $importers->expects($this->once())
      ->method('createInstance')
      ->with('pub_search_query_loader')
      ->willReturn($importer);

    $tester = new CommandTester($this->createCommand($importers));
    $this->assertSame(Command::SUCCESS, $tester->execute([
      '--username' => $this->username,
      '--pmid' => '123, , 456',
      '--schema-name' => 'test_chado',
      '--create-contact' => '1',
    ]));
    $this->assertStringContainsString(
      'Imported 2 publications:',
      $tester->getDisplay(),
    );
    $this->assertStringContainsString('1: Citation A', $tester->getDisplay());
    $this->assertStringContainsString('2: Citation B', $tester->getDisplay());
  }

  /**
   * Tests the "tripal-chado:import-pub" command using a saved query name.
   *
   * @return void
   *   No return value.
   */
  public function testImportSavedQueryByName(): void {
    $criteria = ['search_terms' => 'carrot'];
    $query = (object) [
      'name' => 'Carrot publications',
      'pub_library_query_id' => 42,
      'disabled' => 0,
      'criteria' => serialize($criteria),
    ];
    $other = (object) [
      'name' => 'Other publications',
      'pub_library_query_id' => 99,
    ];

    $library = $this->createMock(TripalPubLibraryManager::class);
    $library->expects($this->once())
      ->method('getSearchQueries')
      ->willReturn([$other, $query]);
    $library->expects($this->once())
      ->method('getSearchQuery')
      ->with(42)
      ->willReturn($query);

    $importer = $this->createMock(PubSearchQueryImporter::class);
    $importer->expects($this->once())
      ->method('setArguments')
      ->with(['run_args' => [
        'criteria' => $criteria,
        'schema_name' => 'test_chado',
        'uid' => $this->uid,
        'return_citations' => TRUE,
      ]]);
    $importer->expects($this->once())
      ->method('run')
      ->willReturn(['Carrot citation']);

    $importers = $this->createMock(TripalImporterManager::class);
    $importers->expects($this->once())
      ->method('createInstance')
      ->with('pub_search_query_loader')
      ->willReturn($importer);

    $this->assertResult([
      '--name' => 'Carrot publications',
      '--username' => $this->username,
      '--schema-name' => 'test_chado',
    ], Command::SUCCESS, 'Imported: Carrot citation',
      $this->createCommand($importers, $library));
  }

  /**
   * Tests the "tripal-chado:import-pub" command using saved query IDs.
   *
   * @return void
   *   No return value.
   */
  public function testImportSavedQueriesById(): void {
    $criteria = [
      '12' => ['search_terms' => 'carrot'],
      '34' => ['search_terms' => 'genetics'],
    ];
    $library = $this->createMock(TripalPubLibraryManager::class);
    $library->expects($this->exactly(2))
      ->method('getSearchQuery')
      ->willReturnCallback(function ($id) use ($criteria) {
        $this->assertIsInt($id);
        $this->assertArrayHasKey($id, $criteria);
        return (object) [
          'disabled' => 0,
          'criteria' => serialize($criteria[$id]),
        ];
      });

    $importer = $this->createMock(PubSearchQueryImporter::class);
    $received = [];
    $importer->expects($this->exactly(2))
      ->method('setArguments')
      ->willReturnCallback(function ($arguments) use (&$received): void {
        $received[] = $arguments;
      });
    $importer->expects($this->exactly(2))
      ->method('run')
      ->willReturnOnConsecutiveCalls(['Citation 12'], ['Citation 34']);

    $importers = $this->createMock(TripalImporterManager::class);
    $importers->expects($this->once())
      ->method('createInstance')
      ->with('pub_search_query_loader')
      ->willReturn($importer);

    $tester = new CommandTester($this->createCommand($importers, $library));
    $this->assertSame(Command::SUCCESS, $tester->execute([
      '--id' => ' 12, , 34 ',
      '--username' => $this->username,
      '--schema-name' => 'test_chado',
    ]));
    $this->assertSame([
      ['run_args' => [
        'criteria' => $criteria['12'],
        'schema_name' => 'test_chado',
        'uid' => $this->uid,
        'return_citations' => TRUE,
      ]],
      ['run_args' => [
        'criteria' => $criteria['34'],
        'schema_name' => 'test_chado',
        'uid' => $this->uid,
        'return_citations' => TRUE,
      ]],
    ], $received);
    $this->assertStringContainsString(
      'Imported: Citation 12',
      $tester->getDisplay(),
    );
    $this->assertStringContainsString(
      'Imported: Citation 34',
      $tester->getDisplay(),
    );
  }

  /**
   * Tests the "tripal-chado:import-pub" command with a disabled query.
   *
   * @return void
   *   No return value.
   */
  public function testDisabledSavedQuery(): void {
    $library = $this->createMock(TripalPubLibraryManager::class);
    $library->expects($this->once())
      ->method('getSearchQuery')
      ->with(42)
      ->willReturn((object) ['disabled' => 1]);
    $importers = $this->createMock(TripalImporterManager::class);
    $importers->expects($this->never())->method('createInstance');
    $this->assertResult([
      '--id' => '42',
      '--username' => $this->username,
    ], Command::FAILURE, 'Query "42" is missing or disabled.',
      $this->createCommand($importers, $library));
  }

}
