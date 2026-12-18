<?php

declare(strict_types=1);

namespace Drupal\Tests\tripal_chado\Kernel\Command;

use Drupal\Tests\tripal_chado\Kernel\ChadoTestKernelBase;
use Drupal\tripal_chado\Command\ChadoCheckTermsAgainstYamlCommand;
use Drupal\tripal_chado\Database\ChadoConnection;
use Drupal\tripal_chado\Entity\ChadoTermMapping;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests the migrated Chado content-term checking command.
 */
#[Group('bio-cv')]
#[Group('dr-command')]
#[RunTestsInSeparateProcesses]
class ChadoCheckTermsAgainstYamlCommandTest extends ChadoTestKernelBase {

  /**
   * Modules required by the test.
   *
   * @var array
   */
  protected static $modules = ['system', 'tripal', 'tripal_chado'];

  /**
   * Connection to the prepared test Chado schema.
   *
   * @var \Drupal\tripal_chado\Database\ChadoConnection
   */
  protected ChadoConnection $chadoConnection;

  /**
   * {@inheritdoc}
   *
   * @return void
   *   No return value.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->chadoConnection = $this->getTestSchema(
      ChadoTestKernelBase::PREPARE_TEST_CHADO,
    );
    ChadoTermMapping::refreshMapping(
      'config/install/tripal.tripal_content_terms.chado_content_terms',
    );
  }

  /**
   * Executes the "tripal-chado:trp-check-terms" command.
   *
   * @param array $options
   *   Command options.
   *
   * @return array
   *   The exit code and captured console output.
   */
  private function runCommand(array $options): array {
    $command = new ChadoCheckTermsAgainstYamlCommand(
      $this->container->get('config.factory'),
      $this->container->get('tripal.dbx'),
      $this->chadoConnection,
    );
    $tester = new CommandTester($command);
    $status = $tester->execute($options, ['interactive' => FALSE]);
    return [$status, $tester->getDisplay()];
  }

  /**
   * Returns noninteractive options for a prepared test schema.
   *
   * @param array $overrides
   *   Additional or replacement command options.
   *
   * @return array
   *   Command options.
   */
  private function options(array $overrides = []): array {
    return array_replace([
      '--chado_schema' => $this->testSchemaName,
      '--auto-expand' => TRUE,
      '--auto-fix' => TRUE,
    ], $overrides);
  }

  /**
   * Tests the "tripal-chado:trp-check-terms" command's schema validation.
   *
   * @return void
   *   No return value.
   */
  public function testSchemaValidation(): void {
    [$status, $output] = $this->runCommand([]);
    $this->assertSame(Command::INVALID, $status);
    $this->assertStringContainsString(
      'The --chado_schema option is required.',
      $output,
    );

    [$status, $output] = $this->runCommand([
      '--chado_schema' => $this->testSchemaName . 'x',
    ]);
    $this->assertSame(Command::FAILURE, $status);
    // Symfony Console's SymfonyStyle::error() wraps long messages based
    // on the terminal width, so remove whitespace before assertion.
    $this->assertStringContainsString(
      sprintf(
        'The specified Chado schema "%s" does not exist.',
        $this->testSchemaName . 'x',
      ),
      trim(preg_replace('/\s+/', ' ', $output)),
    );
  }

  /**
   * Tests the "tripal-chado:trp-check-terms" command on prepared Chado.
   *
   * @return void
   *   No return value.
   */
  public function testPreparedChado(): void {
    [$status, $output] = $this->runCommand($this->options());
    $this->assertSame(Command::SUCCESS, $status);
    $this->assertStringContainsString(
      'There are no errors associated with this chado instance',
      $output,
    );
    $this->assertStringContainsString(
      'There are no warnings associated with this chado instance',
      $output,
    );
  }

  /**
   * Tests the "tripal-chado:trp-check-terms" command's CV auto-fix.
   *
   * @return void
   *   No return value.
   */
  public function testVocabularyDefinitionFix(): void {
    $this->chadoConnection->update('1:cv')
      ->fields(['definition' => 'CHANGED CV DEFINITION'])
      ->condition('cv.name', 'germplasm_ontology')
      ->execute();

    [$status, $output] = $this->runCommand($this->options());
    $this->assertSame(Command::SUCCESS, $status);
    $this->assertStringContainsString('CHANGED CV DEFINITION', $output);
    $this->assertStringContainsString(
      'Vocabularies have been updated to match our expectations.',
      $output,
    );
    [, $output] = $this->runCommand($this->options());
    $this->assertStringContainsString(
      'There are no warnings associated with this chado instance',
      $output,
    );
  }

  /**
   * Tests the "tripal-chado:trp-check-terms" command's DB auto-fix.
   *
   * @return void
   *   No return value.
   */
  public function testIdSpaceFix(): void {
    $this->chadoConnection->update('1:db')
      ->fields([
        'description' => 'CHANGED DB DESCRIPTION',
        'urlprefix' => 'CHANGED URL PREFIX',
        'url' => 'CHANGED URL',
      ])
      ->condition('db.name', 'PMID')
      ->execute();

    [, $output] = $this->runCommand($this->options());
    foreach ([
      'CHANGED DB DESCRIPTION',
      'CHANGED URL PREFIX',
      'CHANGED URL',
      'ID Spaces have been updated to match our expectations.',
    ] as $message) {
      $this->assertStringContainsString($message, $output);
    }
  }

  /**
   * Tests the "tripal-chado:trp-check-terms" command's YAML checks.
   *
   * @return void
   *   No return value.
   */
  public function testYamlErrors(): void {
    $config = $this->container->get('config.factory')->getEditable(
      'tripal.tripal_content_terms.chado_content_terms',
    );
    $original = $config->get('vocabularies');
    try {
      $changed = $original;
      $changed[0]['terms'][] = $changed[0]['terms'][0];
      $config->set('vocabularies', $changed)->save();
      [, $output] = $this->runCommand($this->options());
      $this->assertStringContainsString(
        'YAML Issues: Duplicated term definitions',
        $output,
      );
      $this->assertStringContainsString('was defined more than once', $output);

      $changed = $original;
      $changed[0]['terms'][0]['id'] =
        'XXX' . $changed[0]['terms'][0]['id'];
      $config->set('vocabularies', $changed)->save();
      [, $output] = $this->runCommand($this->options());
      $this->assertStringContainsString(
        'ID Space(s) missing from your YAML file',
        $output,
      );

      $changed = $original;
      unset($changed[0]['idSpaces']);
      $config->set('vocabularies', $changed)->save();
      [, $output] = $this->runCommand($this->options());
      $this->assertStringContainsString(
        'There were no ID Spaces at all defined',
        $output,
      );
    }
    finally {
      $config->set('vocabularies', $original)->save();
    }
  }

  /**
   * Tests the "tripal-chado:trp-check-terms" command's term definition fix.
   *
   * @return void
   *   No return value.
   */
  public function testTermDefinitionFix(): void {
    $this->chadoConnection->update('1:cvterm')
      ->fields(['definition' => 'CHANGED CVTERM DEFINITION'])
      ->condition('cvterm.name', 'Identifier')
      ->execute();
    [, $output] = $this->runCommand($this->options());
    $this->assertStringContainsString('CHANGED CVTERM DEFINITION', $output);
    $this->assertStringContainsString(
      'Terms have been updated to match our expectations.',
      $output,
    );
    [, $output] = $this->runCommand($this->options());
    $this->assertStringContainsString(
      'There are no warnings associated with this chado instance',
      $output,
    );
  }

  /**
   * Tests the "tripal-chado:trp-check-terms" command's obsolete CV handling.
   *
   * @return void
   *   No return value.
   */
  public function testObsoleteVocabulary(): void {
    $buddy = $this->container->get('tripal_chado.chado_buddy')
      ->createInstance('chado_cvterm_buddy', []);
    $cv = [
      'cv.name' => 'organism_property',
      'cv.definition' => 'An obsolete local vocabulary',
    ];
    $buddy->insertCv($cv, []);
    $buddy->insertCvterm($cv + [
      'db.name' => 'local',
      'dbxref.accession' => '0000000X',
      'cvterm.name' => 'plant_mood',
      'cvterm.definition' => 'A test term',
    ], []);

    [, $output] = $this->runCommand($this->options([
      '--auto-fix' => FALSE,
      '--no-fix' => TRUE,
    ]));
    $this->assertStringContainsString('obsolete vocabularies (CVs)', $output);
    $this->assertStringNotContainsString(
      'Removed 1 obsolete controlled vocabularies',
      $output,
    );

    [, $output] = $this->runCommand($this->options());
    $this->assertStringContainsString(
      'Removed 1 obsolete controlled vocabularies',
      $output,
    );
    $this->assertEmpty($buddy->getCv(['cv.name' => 'organism_property']));
  }

  /**
   * Tests the "tripal-chado:trp-check-terms" command with an incorrect CV.
   *
   * @return void
   *   No return value.
   */
  public function testWrongCv(): void {
    $buddy = $this->container->get('tripal_chado.chado_buddy')
      ->createInstance('chado_cvterm_buddy', []);

    $cvterm = $buddy->getCvterm(['cvterm.name' => 'Identifier']);
    $this->assertNotEmpty($cvterm);

    $cvtermId = $cvterm[0]->getValue('cvterm.cvterm_id');
    $originalCvId = $cvterm[0]->getValue('cvterm.cv_id');

    try {
      $this->chadoConnection->update('1:cvterm')
        ->fields(['cv_id' => 1])
        ->condition('cvterm_id', $cvtermId)
        ->execute();

      [$status, $output] = $this->runCommand($this->options());

      $this->assertSame(Command::SUCCESS, $status);
      $this->assertStringContainsString(
        'Wrong cv (cvterm validated by dbxref)',
        $output,
      );
      $this->assertStringContainsString(
        'Term(s) with a key deviation from what is expected',
        $output,
      );
    }
    finally {
      $this->chadoConnection->update('1:cvterm')
        ->fields(['cv_id' => $originalCvId])
        ->condition('cvterm_id', $cvtermId)
        ->execute();
    }
  }

  /**
   * Tests the "tripal-chado:trp-check-terms" command with a broken DBXREF.
   *
   * @return void
   *   No return value.
   */
  public function testBrokenDbxrefConnection(): void {
    $buddyManager = $this->container->get('tripal_chado.chado_buddy');

    $dbxrefBuddy = $buddyManager->createInstance(
      'chado_dbxref_buddy',
      [],
    );
    $cvtermBuddy = $buddyManager->createInstance(
      'chado_cvterm_buddy',
      [],
    );

    $dbxref = $dbxrefBuddy->insertDbxref([
      'db.name' => 'local',
      'dbxref.accession' => 'TREE3',
    ]);

    $newDbxrefId = $dbxref->getValue('dbxref.dbxref_id');

    $terms = $cvtermBuddy->getCvterm([
      'cvterm.name' => 'array design',
    ]);
    $this->assertNotEmpty($terms);

    $cvtermId = $terms[0]->getValue('cvterm.cvterm_id');
    $originalDbxrefId = $terms[0]->getValue('dbxref.dbxref_id');

    try {
      $this->chadoConnection->update('1:cvterm')
        ->fields(['dbxref_id' => $newDbxrefId])
        ->condition('cvterm_id', $cvtermId)
        ->execute();

      [$status, $output] = $this->runCommand($this->options());

      $this->assertSame(Command::SUCCESS, $status);
      $this->assertStringContainsString(
        'Broken Connection between cvterm + dbxref',
        $output,
      );
      $this->assertStringContainsString(
        'Term(s) with a key deviation from what is expected',
        $output,
      );
    }
    finally {
      $this->chadoConnection->update('1:cvterm')
        ->fields(['dbxref_id' => $originalDbxrefId])
        ->condition('cvterm_id', $cvtermId)
        ->execute();
    }
  }

  /**
   * Tests the "tripal-chado:trp-check-terms" command with an incorrect DB.
   *
   * @return void
   *   No return value.
   */
  public function testWrongDbxrefDatabase(): void {
    $buddy = $this->container->get('tripal_chado.chado_buddy')
      ->createInstance('chado_cvterm_buddy', []);

    $terms = $buddy->getCvterm([
      'cvterm.name' => 'genome assembly',
    ]);
    $this->assertNotEmpty($terms);

    $dbxrefId = $terms[0]->getValue('dbxref.dbxref_id');
    $originalDbId = $terms[0]->getValue('db.db_id');

    try {
      $this->chadoConnection->update('1:dbxref')
        ->fields(['db_id' => $originalDbId + 1])
        ->condition('dbxref_id', $dbxrefId)
        ->execute();

      [$status, $output] = $this->runCommand($this->options());

      $this->assertSame(Command::SUCCESS, $status);
      $this->assertStringContainsString(
        'Wrong db but dbxref connected to right cvterm',
        $output,
      );
      $this->assertStringContainsString(
        'Term(s) with a key deviation from what is expected',
        $output,
      );
    }
    finally {
      $this->chadoConnection->update('1:dbxref')
        ->fields(['db_id' => $originalDbId])
        ->condition('dbxref_id', $dbxrefId)
        ->execute();
    }
  }

  /**
   * Tests the "tripal-chado:trp-check-terms" command with a wrong accession.
   *
   * @return void
   *   No return value.
   */
  public function testWrongDbxrefAccession(): void {
    $buddy = $this->container->get('tripal_chado.chado_buddy')
      ->createInstance('chado_cvterm_buddy', []);

    $terms = $buddy->getCvterm([
      'cvterm.name' => 'genome assembly',
    ]);
    $this->assertNotEmpty($terms);

    $dbxrefId = $terms[0]->getValue('dbxref.dbxref_id');
    $originalAccession = $terms[0]->getValue('dbxref.accession');

    try {
      $this->chadoConnection->update('1:dbxref')
        ->fields(['accession' => 'WRONG_ACCESSION'])
        ->condition('dbxref_id', $dbxrefId)
        ->execute();

      [$status, $output] = $this->runCommand($this->options());

      $this->assertSame(Command::SUCCESS, $status);
      $this->assertStringContainsString(
        'Wrong or Missing dbxref',
        $output,
      );
      $this->assertStringContainsString(
        'Term(s) with a key deviation from what is expected',
        $output,
      );
    }
    finally {
      $this->chadoConnection->update('1:dbxref')
        ->fields(['accession' => $originalAccession])
        ->condition('dbxref_id', $dbxrefId)
        ->execute();
    }
  }

}
