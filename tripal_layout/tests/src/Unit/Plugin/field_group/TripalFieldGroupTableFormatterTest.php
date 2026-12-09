<?php

namespace Drupal\Tests\tripal_layout\Unit\Plugin\field_group;

use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\field\FieldConfigInterface;
use Drupal\field_group\FieldGroupFormatterBase;
use Drupal\Tests\UnitTestCase;
use Drupal\tripal_layout\Plugin\field_group\FieldGroupFormatter\TripalFieldGroupTableFormatter;
use Drupal\Tests\tripal_layout\Unit\Plugin\field_group\TestTripalFieldGroupTableFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests TripalFieldGroupTableFormatter.
 */
#[Group('tripal_layout')]
#[CoversClass(TripalFieldGroupTableFormatter::class)]
#[RunTestsInSeparateProcesses]
class TripalFieldGroupTableFormatterTest extends UnitTestCase {

  /**
   * Module handler mock.
   *
   * @var \Drupal\Core\Extension\ModuleHandlerInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $moduleHandler;

  /**
   * Entity field manager mock.
   *
   * @var \Drupal\Core\Entity\EntityFieldManagerInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $entityFieldManager;

  /**
   * Mock field group.
   *
   * @var object
   */
  protected $group;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->moduleHandler = $this->createMock(ModuleHandlerInterface::class);
    $this->entityFieldManager = $this->createMock(EntityFieldManagerInterface::class);

    $this->group = (object) [
      'label' => 'Test Group',
      'group_name' => 'test_group',
    ];

  }

  /**
   * Creates formatter instance.
   */
  protected function getFormatter(array $settings = [], string $context = 'view'): TestTripalFieldGroupTableFormatter {

    $this->group->context = $context;
    $formatter = new TestTripalFieldGroupTableFormatter(
      'tripal_field_group_table',
      [],
      $this->group,
      $settings,
      'Test Label',
      $this->moduleHandler,
      $this->entityFieldManager
    );

    return $formatter;
  }

  /**
   * Tests default context settings.
   */
  public function testDefaultContextSettings(): void {
    $settings = TripalFieldGroupTableFormatter::defaultContextSettings('view');

    $this->assertEquals(
      TripalFieldGroupTableFormatter::DISPLAY_ABOVE,
      $settings['label_visibility']
    );

    $this->assertEquals(
      TripalFieldGroupTableFormatter::DISPLAY_ABOVE,
      $settings['desc_visibility']
    );

    $this->assertFalse($settings['table_row_striping']);
    $this->assertFalse($settings['always_show_field_label']);
    $this->assertFalse($settings['always_show_field_value']);
    $this->assertFalse($settings['hide_table_if_empty']);
  }

  /**
   * Tests summary text.
   */
  public function testSettingsSummary(): void {
    // Create a mock t() as settingsSummary calls that.
    $translation = $this->createMock(TranslationInterface::class);
    $translation->method('translate')
      ->willReturnCallback(
        fn ($string, array $args = []) => strtr($string, $args)
      );
    \Drupal::setContainer(new \Symfony\Component\DependencyInjection\ContainerBuilder());
    \Drupal::getContainer()->set('string_translation', $translation);

    $formatter = $this->getFormatter();

    $items = $formatter->settingsSummary();
    $all_strings = '';
    foreach ($items as $item) {
      $all_strings .= $item->getUntranslatedString() . "\n";
    }

    $this->assertStringContainsString(
      'Display results as a 2 column table.',
      $all_strings
    );
  }

  /**
   * Tests table CSS classes.
   */
  public function testGetTableCssClasses(): void {
    $formatter = $this->getFormatter();

    $classes = $formatter->callGetTableCssClasses([
      '#entity_type' => 'node',
      '#bundle' => 'article',
      '#mode' => 'full',
    ]);

    $this->assertContains('table', $classes);
    $this->assertContains('node-article-full', $classes);
  }

  /**
   * Tests header generation.
   */
  public function testGetTableHeader(): void {
    $formatter = $this->getFormatter([
      'first_column' => 'Field',
      'second_column' => 'Value',
    ]);

    $this->assertEquals(
      ['Field', 'Value'],
      $formatter->callGetTableHeader()
    );
  }

  /**
   * Tests title extraction.
   */
  public function testGetElementTitleData(): void {
    $formatter = $this->getFormatter();

    $result = $formatter->callGetElementTitleData([
      '#title' => 'Gene',
      '#required' => TRUE,
    ]);

    $this->assertEquals('Gene', $result['title']);
    $this->assertTrue($result['required']);
  }

  /**
   * Tests recursive title extraction.
   */
  public function testGetElementTitleDataNested(): void {
    $formatter = $this->getFormatter();

    $result = $formatter->callGetElementTitleData([
      'child' => [
        '#title' => 'Organism',
        '#required' => FALSE,
      ],
    ]);

    $this->assertEquals('Organism', $result['title']);
    $this->assertFalse($result['required']);
  }

  /**
   * Tests title hiding in view context.
   */
  public function testHideElementTitleView(): void {
    $formatter = $this->getFormatter([], 'view');

    $element = [
      '#title' => 'Gene',
      '#label_display' => 'above',
    ];

    $formatter->callHideElementTitle($element);

    $this->assertEquals(
      'hidden',
      $element['#label_display']
    );
  }

  /**
   * Tests title hiding in form context.
   */
  public function testHideElementTitleForm(): void {
    $formatter = $this->getFormatter([], 'form');

    $element = [
      '#type' => 'textfield',
      '#title' => 'Gene',
    ];

    $formatter->callHideElementTitle($element);

    $this->assertEquals(
      'invisible',
      $element['#title_display']
    );
  }

  /**
   * Tests view row with label above.
   */
  public function testBuildRowViewLabelAbove(): void {

    $formatter = $this->getFormatter();

    $element = [
      '#title' => 'Gene',
      '#label_display' => 'above',
      '#markup' => 'AT1G01010',
    ];

    $row = $formatter->callBuildRowView($element);

    $this->assertEquals(
      'Gene',
      $row['data'][0]['data']['#markup']
    );

    $this->assertTrue($row['data'][0]['header']);
  }

  /**
   * Tests merged cells.
   */
  public function testBuildRowViewMergedCells(): void {

    $formatter = $this->getFormatter([
      'empty_label_behavior' => TripalFieldGroupTableFormatter::EMPTY_LABEL_MERGE,
    ]);

    $element = [
      '#markup' => 'value',
    ];

    $row = $formatter->callBuildRowView($element);

    $this->assertEquals(
      2,
      $row['data'][0]['colspan']
    );
  }

  /**
   * Tests always show field label.
   */
  public function testBuildRowViewAlwaysShowFieldLabel(): void {

    $formatter = $this->getFormatter([
      'always_show_field_label' => TRUE,
    ]);

    $element = [
      '#title' => 'Analysis',
      '#markup' => 'Example',
    ];

    $row = $formatter->callBuildRowView($element);

    $this->assertEquals(
      'Analysis',
      $row['data'][0]['data']['#markup']
    );
  }

  /**
   * Tests form row generation.
   */
  public function testBuildRowForm(): void {

    $formatter = $this->getFormatter([], 'form');

    $element = [
      '#type' => 'textfield',
      '#title' => 'Gene',
    ];

    $row = $formatter->callBuildRowForm($element);

    $this->assertEquals(
      'Gene',
      $row['data'][0]['data']['#title']
    );
  }

  /**
   * Tests additional header content.
   */
  public function testBuildAdditionalContentHeader(): void {

    $formatter = $this->getFormatter([
      'label_visibility' => TripalFieldGroupTableFormatter::DISPLAY_ABOVE,
      'desc_visibility' => TripalFieldGroupTableFormatter::DISPLAY_ABOVE,
      'desc' => 'Description text',
    ]);

    $build = $formatter->callBuildAdditionalContent(
      TripalFieldGroupTableFormatter::ADD_CONTENT_HEADER
    );

    $this->assertArrayHasKey('label', $build);
    $this->assertArrayHasKey('desc', $build);

    $this->assertEquals(
      'Test Group',
      $build['label']['#title']
    );

    $this->assertEquals(
      'Description text',
      $build['desc']['#value']
    );
  }

  /**
   * Tests row item placeholder generation.
   */
  public function testGetRowItemPlaceholder(): void {

    $fieldDefinition = $this->createMock(FieldConfigInterface::class);

    $fieldDefinition->method('label')
      ->willReturn('Blast Hits');

    $this->entityFieldManager
      ->expects($this->once())
      ->method('getFieldDefinitions')
      ->with('tripal_entity', 'analysis')
      ->willReturn([
        'field_blast_hits' => $fieldDefinition,
      ]);

    $formatter = $this->getFormatter([
      'always_show_field_value' => TRUE,
      'empty_field_placeholder' => '(none)',
    ]);

    $item = $formatter->callGetRowItem([
      '#entity_type' => 'tripal_entity',
      '#bundle' => 'analysis',
    ], 'field_blast_hits');

    $this->assertEquals(
      'Blast Hits',
      $item['#title']
    );

    $this->assertEquals(
      '(none)',
      $item['#markup']
    );

    $this->assertEquals(
      'above',
      $item['#label_display']
    );
  }

  /**
   * Tests buildRow wrapper.
   */
  public function testBuildRow(): void {

    $formatter = $this->getFormatter();

    $element = [
      'field_test' => [
        '#title' => 'Field',
        '#label_display' => 'above',
        '#markup' => 'Value',
      ],
    ];

    $row = $formatter->callBuildRow($element, 'field_test');

    $this->assertContains('table-row', $row['class']);
    $this->assertTrue($row['no_striping']);
  }

}
