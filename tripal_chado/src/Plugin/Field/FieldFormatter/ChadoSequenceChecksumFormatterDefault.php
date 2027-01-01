<?php

namespace Drupal\tripal_chado\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tripal\TripalField\Attribute\TripalFieldFormatter;
use Drupal\tripal_chado\TripalField\ChadoFormatterBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Plugin implementation of Default Tripal field formatter for sequence data.
 */
#[TripalFieldFormatter(
  id: 'chado_sequence_checksum_formatter_default',
  label: new TranslatableMarkup('Chado Sequence checksum Formatter'),
  description: new TranslatableMarkup('A chado sequence checksum formatter'),
  field_types: [
    'chado_sequence_checksum_type_default',
  ],
)]
class ChadoSequenceChecksumFormatterDefault extends ChadoFormatterBase {

  /**
   * {@inheritdoc}
   */
  public static function defaultSettings(): array {
    $settings = parent::defaultSettings();
    $settings['case_setting'] = '0';
    return $settings;
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $elements = [];
    $case_setting = $this->getSetting('case_setting');
    foreach($items as $delta => $item) {
      $seqlen_val = $item->get('seqlen')->getString();
      if ( intval($seqlen_val) > 0 ) {
        $value = $item->get('md5checksum')->getString();
        if ($case_setting == 'u') {
          $value = strtoupper($value);
        }
        elseif ($case_setting == 'l') {
          $value = strtolower($value);
        }
        $elements[$delta] = [
          "#markup" => $value,
        ];
      } 
    }

    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsForm(array $form, FormStateInterface $form_state): array {
    $form = parent::settingsForm($form, $form_state);

    $form['case_setting'] = [
      '#title' => $this->t('Convert to upper or lower case'),
      '#description' => $this->t('Select preferred case for the checksum'),
      '#type' => 'select',
      '#options' => ['0' => 'As stored', 'u' => 'Upper case', 'l' => 'Lower case'],
      '#default_value' => $this->getSetting('case_setting'),
      '#required' => FALSE,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary(): array {
    $summary = parent::settingsSummary();
    $summary[] = $this->t('Set display format');
    return $summary;
  }

}
