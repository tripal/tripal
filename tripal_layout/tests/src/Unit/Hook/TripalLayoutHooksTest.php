<?php

declare(strict_types=1);

namespace Drupal\Tests\tripal_layout\Unit\Hook;

use Drupal\Tests\UnitTestCase;
use Drupal\tripal_layout\Hook\TripalLayoutHooks;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests tripalFieldGroupTableRowsAlter().
 */
#[Group('tripal_layout')]
#[RunTestsInSeparateProcesses]
class TripalLayoutHooksTest extends UnitTestCase {

  /**
   * Tests that empty multi-value fields are removed in view mode.
   */
  public function testRemovesEmptyMultiValueFields(): void {

    $element = [
      '#mode' => 'view',

      'field_keep' => [
        0 => [
          '#markup' => 'Some value',
        ],
      ],

      'field_remove' => [
        0 => [
          '#cache' => [],
        ],
      ],
    ];

    $children = [
      'field_keep',
      'field_remove',
    ];

    $hooks = new TripalLayoutHooks();

    $hooks->tripalFieldGroupTableRowsAlter($element, $children);

    $this->assertArrayHasKey('field_keep', $element);
    $this->assertArrayNotHasKey('field_remove', $element);

    $this->assertContains('field_keep', $children);
    $this->assertNotContains('field_remove', $children);
  }

  /**
   * Tests that non-view mode returns immediately.
   */
  public function testSkipsNonViewMode(): void {

    $element = [
      '#mode' => 'form',

      'field_empty' => [
        0 => [
          '#cache' => [],
        ],
      ],
    ];

    $children = [
      'field_empty',
    ];

    $hooks = new TripalLayoutHooks();

    $hooks->tripalFieldGroupTableRowsAlter($element, $children);

    $this->assertArrayHasKey('field_empty', $element);
    $this->assertEquals(['field_empty'], $children);
  }

  /**
   * Tests that single-value fields are ignored.
   */
  public function testSingleValueFieldsAreNotRemoved(): void {

    $element = [
      '#mode' => 'view',

      'field_single' => [
        '#cache' => [],
      ],
    ];

    $children = [
      'field_single',
    ];

    $hooks = new TripalLayoutHooks();

    $hooks->tripalFieldGroupTableRowsAlter($element, $children);

    $this->assertArrayHasKey('field_single', $element);
    $this->assertEquals(['field_single'], $children);
  }

  /**
   * Tests that fields containing renderable content are retained.
   */
  public function testRenderableMultiValueFieldIsRetained(): void {

    $element = [
      '#mode' => 'view',

      'field_markup' => [
        0 => [
          '#markup' => 'Value',
        ],
      ],

      'field_theme' => [
        0 => [
          '#theme' => 'item_list',
        ],
      ],

      'field_url' => [
        0 => [
          '#url' => 'https://example.org',
        ],
      ],
    ];

    $children = [
      'field_markup',
      'field_theme',
      'field_url',
    ];

    $hooks = new TripalLayoutHooks();

    $hooks->tripalFieldGroupTableRowsAlter($element, $children);

    $this->assertArrayHasKey('field_markup', $element);
    $this->assertArrayHasKey('field_theme', $element);
    $this->assertArrayHasKey('field_url', $element);

    $this->assertCount(3, $children);
  }

}
