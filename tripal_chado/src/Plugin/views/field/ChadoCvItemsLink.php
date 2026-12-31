<?php

namespace Drupal\tripal_chado\Plugin\views\field;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Field handler to present a link to show cvterms in one CV.
 *
 * @ingroup views_field_handlers
 */
#[ViewsField('chado_cv_items_link')]
class ChadoCvItemsLink extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function query() {
    // Do nothing -- to override the parent query.
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values): string|MarkupInterface {
    $cv_name = $values->cv_name;
    $url = Url::fromUserInput('/admin/tripal/terms/chado_cvterm?name=' . $cv_name)->toString();
    $html = '<a href="' . $url . '">Terms</a>';
    $markup = new Markup();

    return $markup->create($html);
  }

}
