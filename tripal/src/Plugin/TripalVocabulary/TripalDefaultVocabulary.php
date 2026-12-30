<?php

namespace Drupal\tripal\Plugin\TripalVocabulary;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tripal\TripalVocabTerms\TripalVocabularyBase;
use Drupal\tripal\TripalVocabTerms\Attribute\TripalVocabulary;

/**
 * Default implementation of the TripalVocabularyBase.
 */
#[TripalVocabulary(
  id: 'tripal_default_vocabulary',
  label: new TranslatableMarkup('Default Tripal Vocabulary Plugin'),
)]
class TripalDefaultVocabulary extends TripalVocabularyBase {
  /**
   * An instance of the TripalLogger.
   *
   * @var \Drupal\tripal\Services\TripalLogger
   */
  protected $messageLogger = NULL;

  /**
   * A simple boolean to prevent Chado queries if the vocabulary isn't valid.
   *
   * @var bool
   */
  protected $is_valid = FALSE;

  /**
   * {@inheritdoc}
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);

    // Instantiate the TripalLogger.
    $this->messageLogger = \Drupal::service('tripal.logger');
  }

  /**
   * Loads the vocabulary record.
   *
   * @return object|null
   *   An associative array containing the list of vocabularies.
   */
  protected function loadVocab() {

    $conn = \Drupal::service('database');
    $query = $conn->select('tripal_terms_vocabs', 'vocabs')
      ->condition('name', $this->getName(), '=')
      ->fields('vocabs', ['name', 'label', 'url', 'idspaces']);
    $result = $query->execute();
    if ($result) {
      return $result->fetchAssoc();
    }
    return NULL;
  }

  /**
   * {@inheritDoc}
   */
  public function getIdSpaceNames(): array {
    $cv = $this->loadVocab();
    $idspaces = unserialize($cv['idspaces']);
    return $idspaces;
  }

  /**
   * {@inheritDoc}
   */
  public function getLabel(): ?string {
    $cv = $this->loadVocab();
    return $cv['label'];
  }

  /**
   * {@inheritDoc}
   */
  public function recordExists(): bool {
    $cv = $this->loadVocab();
    if ($cv and $cv['name'] == $this->getName()) {
      return TRUE;
    }
    return FALSE;
  }

  /**
   * {@inheritDoc}
   */
  public function isValid(): bool {

    // Make sure the name of this collection does not exceeed the allowed
    // size in Chado.
    $name = $this->getName();
    if (!empty($name) and (strlen($name) > 255)) {
      $this->messageLogger->error(
        'TripalDefaultVocabulary: The vocabulary name must not be longer than @size characters. The value provided was: @value',
        ['@size' => 255, '@value' => $this->getName()]
      );
      $this->is_valid = FALSE;
      return FALSE;
    }
    $this->is_valid = TRUE;
    return TRUE;
  }

  /**
   * Returns the namespace of the vocabulary.
   *
   * This should be identical to the name of the collection, and
   * therefore, there is no setter function.
   *
   * @return string
   *   The namespace of the vocabulary.
   */
  public function getNameSpace() {
    return $this->getName();
  }

  /**
   * {@inheritDoc}
   */
  public function destroy() {
    $this->messageLogger->warning('The TripalDefaultVocabulary::destroy() function is currently not implemented');
  }

  /**
   * {@inheritdoc}
   */
  public function getTerms($name, $exact = TRUE): array {
    $this->messageLogger->warning('The TripalDefaultVocabulary::getTerms() function is currently not implemented');
    return [];
  }

  /**
   * {@inheritDoc}
   */
  public function setURL($url): bool {
    // @todo there may be a problem in the future if we are able to
    // associate borrowed terms with a vocabulary.  If we
    // add the ID space of borrowed terms to a vocabulary then
    // setting the URL will be incorrect for those ID spaces.
    // Don't set a value for a vocabulary that isn't valid.
    if (!$this->is_valid) {
      return FALSE;
    }

    // Don't exceed the expected size of the URL for the database.
    if (strlen($url) > 255) {
      $this->messageLogger->error(
        'TripalDefaultVocabulary: The vocabulary name must not be longer than @size characters. The value provided was: @value',
        ['@size' => 255, '@value' => $this->getName()]
      );
      return FALSE;
    }

    // If we don't have any ID spaces then there is no URL.
    $id_spaces = $this->getIdSpaceNames();
    if (count($id_spaces) == 0) {
      $this->messageLogger->error('TripalDefaultVocabulary: Cannot set the URL when no ID spaces are present for the vocabulary.');
      return FALSE;
    }

    // Update the record in the table for the URL for all ID spaces.
    $conn = \Drupal::service('database');
    $update = $conn->update('tripal_terms_vocabs');
    $update = $update->fields(['url' => $url]);
    $update = $update->condition('name', $this->getName(), '=');
    $num_updated = $update->execute();
    if ($num_updated != 1) {
      $this->messageLogger->error(
        'TripalDefaultVocabulary: The URL could not be updated for the vocabulary, "@vocab.',
        ['@vocab' => $this->getName()]
      );
      return FALSE;
    }
    return TRUE;
  }

  /**
   * {@inheritDoc}
   */
  public function getURL(): ?string {
    $cv = $this->loadVocab();
    return $cv['url'];
  }

  /**
   * {@inheritDoc}
   */
  public function setLabel($label): bool {
    // Don't set a value for a vocabulary that isn't valid.
    if (!$this->is_valid) {
      return FALSE;
    }

    // Make sure the label is not too long.
    if (empty($label)) {
      $this->messageLogger->error('TripalDefaultVocabulary: You must provide a label when calling setLabel().');
      return FALSE;
    }
    if (strlen($label) > 255) {
      $this->messageLogger->error(
        'TripalDefaultVocabulary: The label for the vocabulary must not be longer than @size characters. The value provided was: @value',
        ['@size' => 255, '@value' => $label]
      );
      return FALSE;
    }

    // Update the record.
    $chado = \Drupal::service('database');
    $update = $chado->update('tripal_terms_vocabs');
    $update = $update->fields(['label' => $label]);
    $update = $update->condition('name', $this->getName(), '=');
    $num_updated = $update->execute();
    if ($num_updated != 1) {
      $this->messageLogger->error('TripalDefaultVocabulary: The label could not be updated for the vocabulary.');
      return FALSE;
    }
    return TRUE;
  }

  /**
   * {@inheritDoc}
   */
  public function createRecord() {

    // Check if the record already exists in the database, if it
    // doesn't then insert it.  We don't yet have the definition,
    // but that's okay, the name is all that isrequired to create
    // a record in the `cv` table.
    $conn = \Drupal::service('database');
    $vocab = $this->loadVocab();
    if (!$vocab) {
      $query = $conn->insert('tripal_terms_vocabs');
      $query = $query->fields([
        'name' => $this->getName(),
        'idspaces' => serialize([]),
      ]);
      $query->execute();
    }
  }

  /**
   * {@inheritDoc}
   */
  public function addIdSpace($idSpace): bool {

    // Get the ID collection for this idSpace and if it exists
    // then add the idSpace to our list.
    $idsmanager = \Drupal::service('tripal.collection_plugin_manager.idspace');
    $id = $idsmanager->loadCollection($idSpace);
    if ($id) {
      $idspaces = $this->getIdSpaceNames();
      $idspaces[] = $idSpace;
      $conn = \Drupal::service('database');
      $update = $conn->update('tripal_terms_vocabs');
      $update = $update->fields(['idspaces' => serialize($idspaces)]);
      $update = $update->condition('name', $this->getName(), '=');
      $update->execute();
      return TRUE;
    }
    return FALSE;
  }

  /**
   * {@inheritDoc}
   */
  public function removeIdSpace($idSpace): bool {
    $idspaces = $this->getIdSpaceNames();
    $found = FALSE;
    if (in_array($idSpace, $idspaces)) {
      $found = TRUE;
      $idspaces = array_diff($idspaces, [$idSpace]);
      $conn = \Drupal::service('database');
      $update = $conn->update('tripal_terms_vocabs');
      $update = $update->fields(['idspaces' => serialize($idspaces)]);
      $update = $update->condition('name', $this->getName(), '=');
      $update->execute();
    }
    return $found;
  }

}
