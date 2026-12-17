<?php

declare(strict_types=1);

namespace Drupal\Tests\tripal_layout\Unit\Controller;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\EntityDisplayBase;
use Drupal\Tests\UnitTestCase;
use Drupal\tripal_layout\Controller\TripalEntityUILayoutController;

/**
 * Tests TripalEntityUILayoutController::addTripalTableFieldGroup().
 */
class AddTripalTableFieldGroupTest extends UnitTestCase {

  /**
   * Creates a controller with a public wrapper.
   */
  protected function getController(): TripalEntityUILayoutController {
    return new class extends TripalEntityUILayoutController {

      public function callAddTripalTableFieldGroup(
        string $name,
        EntityDisplayBase $display,
        array $settings = []
      ): void {
        $this->addTripalTableFieldGroup($name, $display, $settings);
      }

    };
  }

  /**
   * SetThirdPartySetting() is called with the expected structure.
   */
  public function testAddTripalTableFieldGroup(): void {

    $display = $this->getMockBuilder(EntityViewDisplay::class)
      ->disableOriginalConstructor()
      ->onlyMethods([
        'getThirdPartySettings',
        'setThirdPartySetting',
      ])
      ->getMock();

    $display->expects($this->once())
      ->method('getThirdPartySettings')
      ->with('field_group')
      ->willReturn([]);

    $display->expects($this->once())
      ->method('setThirdPartySetting')
      ->with(
        'field_group',
        'summary_table',
        $this->callback(function (array $group): bool {

          $this->assertSame([], $group['children']);
          $this->assertSame('Summary Table', $group['label']);
          $this->assertSame('parent_group', $group['parent_name']);
          $this->assertSame('content', $group['region']);
          $this->assertSame(10, $group['weight']);
          $this->assertSame('tripal_field_group_table', $group['format_type']);

          $settings = $group['format_settings'];

          $this->assertTrue($settings['show_empty_fields']);
          $this->assertSame('0', $settings['label_visibility']);
          $this->assertSame('Table description', $settings['desc']);
          $this->assertSame('2', $settings['desc_visibility']);
          $this->assertSame('25%', $settings['first_column']);
          $this->assertSame('75%', $settings['second_column']);
          $this->assertSame('3', $settings['empty_label_behavior']);
          $this->assertSame('0', $settings['table_row_striping']);
          $this->assertSame('0', $settings['always_show_field_label']);
          $this->assertSame('-', $settings['empty_field_placeholder']);

          $this->assertSame('summary_table', $settings['id']);
          $this->assertSame(
            'custom-class tripal-layout-table',
            $settings['classes']
          );

          $this->assertTrue($settings['always_show_field_value']);
          $this->assertTrue($settings['hide_table_if_empty']);

          return TRUE;
        })
      );

    $settings = [
      'label' => 'Summary Table',
      'parent_name' => 'parent_group',
      'region' => 'content',
      'weight' => 10,
      'classes' => 'custom-class ',
      'show_empty' => TRUE,
      'label_visibility' => '0',
      'description' => 'Table description',
      'desc_visibility' => '2',
      'first_column' => '25%',
      'second_column' => '75%',
      'empty_label_behavior' => '3',
      'table_row_striping' => '0',
      'always_show_field_label' => '0',
      'empty_field_placeholder' => '-',
      'always_show_field_value' => TRUE,
      'hide_table_if_empty' => TRUE,
    ];

    $this->getController()
      ->callAddTripalTableFieldGroup(
        'summary_table',
        $display,
        $settings
      );
  }

  /**
   * If the field group already exists, setThirdPartySetting() is never called.
   */
  public function testAddTripalTableFieldGroupAlreadyExists(): void {

    $display = $this->getMockBuilder(EntityViewDisplay::class)
      ->disableOriginalConstructor()
      ->onlyMethods([
        'getThirdPartySettings',
        'setThirdPartySetting',
      ])
      ->getMock();

    $display->expects($this->once())
      ->method('getThirdPartySettings')
      ->with('field_group')
      ->willReturn([
        'summary_table' => [],
      ]);

    // This is actually where our assertion exists, expects never.
    $display->expects($this->never())
      ->method('setThirdPartySetting');

    $this->getController()
      ->callAddTripalTableFieldGroup(
        'summary_table',
        $display
      );
  }

}
