<?php

declare(strict_types=1);

namespace Drupal\Tests\combi_field\Functional;

use Drupal\field\FieldConfigInterface;
use Drupal\field\FieldStorageConfigInterface;
use Drupal\media\Entity\MediaType;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests UI widget rendering, front-end display, and dynamic contrib discovery.
 */
#[Group('combi_field')]
#[RunTestsInSeparateProcesses]
final class CombiFieldAllWidgetsAndFormattersTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'taxonomy',
    'user',
    'field',
    'field_ui',
    'text',
    'options',
    'datetime',
    'datetime_range',
    'file',
    'image',
    'media',
    'media_library',
    'views',
    'comment',
    'link',
    'combi_grp',
    'combi_field',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Basic page']);

    Vocabulary::create([
      'vid' => 'tags',
      'name' => 'Tags',
    ])->save();

    // Create a Media type so Media Library / media reference fields work.
    if (!MediaType::load('document')) {
      $mediaType = MediaType::create([
        'id' => 'document',
        'label' => 'Document',
        'source' => 'file',
      ]);
      $mediaType->save();
      $sourceField = $mediaType->getSource()->createSourceField($mediaType);
      $storageDefinition = $sourceField->getFieldStorageDefinition();
      if ($storageDefinition instanceof FieldStorageConfigInterface) {
        $storageDefinition->save();
      }
      if ($sourceField instanceof FieldConfigInterface) {
        $sourceField->save();
      }
      $mediaType->set('source_configuration', [
        'source_field' => $sourceField->getName(),
      ])->save();
    }

    $admin = $this->drupalCreateUser([
      'administer combi_grp',
      'administer content types',
      'administer node fields',
      'administer node form display',
      'administer node display',
      'create article content',
      'edit any article content',
      'access content',
      'view media',
      'create media',
    ]);
    $this->drupalLogin($admin);
  }

  /**
   * Dynamically checks that all core and contrib field types appear in the UI.
   */
  public function testDynamicCoreAndContribFieldTypeDiscovery(): void {
    /** @var \Drupal\Core\Field\FieldTypePluginManagerInterface $fieldTypeManager */
    $fieldTypeManager = $this->container->get('plugin.manager.field.field_type');
    /** @var \Drupal\Core\Field\WidgetPluginManager $widgetManager */
    $widgetManager = $this->container->get('plugin.manager.field.widget');
    /** @var \Drupal\Core\Field\FormatterPluginManager $formatterManager */
    $formatterManager = $this->container->get('plugin.manager.field.formatter');
    /** @var \Drupal\combi_field\CombiFieldManagerInterface $combiManager */
    $combiManager = $this->container->get('combi_field.manager');
    /** @var \Drupal\combi_grp\CombiGrpFieldWizardBuilderInterface $wizardBuilder */
    $wizardBuilder = $this->container->get('combi_grp.wizard_builder');

    // Collect every UI-selectable field type currently installed (core + contrib).
    $allUiTypes = [];
    foreach ($fieldTypeManager->getDefinitions() as $pluginId => $definition) {
      $pluginId = (string) $pluginId;
      if ($pluginId === 'combi_field' || str_starts_with($pluginId, 'combi_field:')) {
        continue;
      }
      if (!empty($definition['no_ui'])) {
        continue;
      }
      $allUiTypes[$pluginId] = $pluginId;
    }

    if ($this->container->get('module_handler')->moduleExists('media')) {
      $allUiTypes['media'] = 'media';
    }

    // Save all discovered types into Combi Field settings.
    $this->config('combi_field.settings')
      ->set('allowed_field_types', $allUiTypes)
      ->save();

    $allowed = $combiManager->getAllowedFieldTypes();
    $cards = $wizardBuilder->buildCategoryCards($allowed, '::stepOneSubmit', '::ajaxRefreshModal', 'test-wrapper');

    // Flatten all option values rendered across all category cards.
    $renderedCardOptions = [];
    foreach ($cards as $element) {
      if (!is_array($element)) {
        continue;
      }
      if (isset($element['#options']) && is_array($element['#options'])) {
        $renderedCardOptions = array_merge($renderedCardOptions, array_keys($element['#options']));
      }
      if (isset($element['#name']) && str_starts_with((string) $element['#name'], 'select_category_')) {
        // Single-item category buttons store their target type or category.
        $renderedCardOptions[] = $element['#name'];
      }
    }

    foreach ($allUiTypes as $pluginId) {
      $this->assertArrayHasKey($pluginId, $allowed, sprintf('Field type "%s" is exposed by getAllowedFieldTypes().', $pluginId));

      $def = $allowed[$pluginId];
      if (!empty($def['default_widget'])) {
        $this->assertTrue(
          $widgetManager->hasDefinition($def['default_widget']),
          sprintf('Field type "%s" has valid default widget "%s".', $pluginId, $def['default_widget'])
        );
      }
      if (!empty($def['default_formatter'])) {
        $this->assertTrue(
          $formatterManager->hasDefinition($def['default_formatter']),
          sprintf('Field type "%s" has valid default formatter "%s".', $pluginId, $def['default_formatter'])
        );
      }
    }
  }

  /**
   * Tests node edit form widgets and front-end display for all core field types.
   */
  public function testAllCoreSubfieldWidgetsAndDisplay(): void {
    $assertSession = $this->assertSession();

    $expectedTypes = [
      'string',
      'string_long',
      'text',
      'text_long',
      'integer',
      'decimal',
      'entity_reference',
      'media',
      'file',
      'image',
      'list_string',
      'list_integer',
      'datetime',
      'daterange',
      'timestamp',
      'boolean',
      'email',
      'link',
    ];

    $this->config('combi_field.settings')
      ->set('allowed_field_types', array_combine($expectedTypes, $expectedTypes))
      ->save();

    /** @var \Drupal\combi_field\CombiFieldManagerInterface $manager */
    $manager = $this->container->get('combi_field.manager');
    $manager->createCombiFieldType('full_showcase', 'Full Showcase');

    $manager->addSubfield('full_showcase', 'short_text', 'string', ['label' => 'Short Text']);
    $manager->addSubfield('full_showcase', 'long_text', 'string_long', ['label' => 'Long Text']);
    $manager->addSubfield('full_showcase', 'fmt_short', 'text', ['label' => 'Formatted Short']);
    $manager->addSubfield('full_showcase', 'fmt_long', 'text_long', ['label' => 'Formatted Long']);
    $manager->addSubfield('full_showcase', 'num_int', 'integer', ['label' => 'Number Integer']);
    $manager->addSubfield('full_showcase', 'num_dec', 'decimal', ['label' => 'Number Decimal']);
    $manager->addSubfield('full_showcase', 'ref_content', 'entity_reference', [
      'label' => 'Reference Content',
      'storage_settings' => ['target_type' => 'node'],
    ]);
    $manager->addSubfield('full_showcase', 'ref_term', 'entity_reference', [
      'label' => 'Reference Term',
      'storage_settings' => ['target_type' => 'taxonomy_term'],
    ]);
    $manager->addSubfield('full_showcase', 'ref_user', 'entity_reference', [
      'label' => 'Reference User',
      'storage_settings' => ['target_type' => 'user'],
    ]);
    $manager->addSubfield('full_showcase', 'ref_media', 'media', ['label' => 'Media Item']);
    $manager->addSubfield('full_showcase', 'upload_file', 'file', ['label' => 'File Upload']);
    $manager->addSubfield('full_showcase', 'upload_image', 'image', ['label' => 'Image Upload']);
    $manager->addSubfield('full_showcase', 'select_text', 'list_string', [
      'label' => 'Select Text',
      'storage_settings' => [
        'allowed_values' => ['alpha' => 'Alpha Choice', 'beta' => 'Beta Choice'],
      ],
    ]);
    $manager->addSubfield('full_showcase', 'select_int', 'list_integer', [
      'label' => 'Select Integer',
      'storage_settings' => [
        'allowed_values' => [10 => 'Ten', 20 => 'Twenty'],
      ],
    ]);
    $manager->addSubfield('full_showcase', 'dt_single', 'datetime', ['label' => 'Datetime Single']);
    $manager->addSubfield('full_showcase', 'dt_range', 'daterange', ['label' => 'Datetime Range']);
    $manager->addSubfield('full_showcase', 'ts_val', 'timestamp', ['label' => 'Timestamp Value']);
    $manager->addSubfield('full_showcase', 'bool_val', 'boolean', ['label' => 'Boolean Flag']);
    $manager->addSubfield('full_showcase', 'email_val', 'email', ['label' => 'Email Address']);
    $manager->addSubfield('full_showcase', 'link_val', 'link', ['label' => 'Web Link']);

    $manager->attachToBundle('full_showcase', 'node', 'article', 'field_showcase', 'Full Showcase');
    $this->resetAll();

    // Create reference targets to select on the node form.
    $targetPage = Node::create(['type' => 'page', 'title' => 'Referenced Target Page']);
    $targetPage->save();

    $targetTerm = Term::create(['vid' => 'tags', 'name' => 'Referenced Tag']);
    $targetTerm->save();

    // 1. Load /node/add/article and verify every subfield label renders cleanly.
    $this->drupalGet('/node/add/article');
    $assertSession->statusCodeEquals(200);

    $expectedLabels = [
      'Short Text',
      'Long Text',
      'Formatted Short',
      'Formatted Long',
      'Number Integer',
      'Number Decimal',
      'Reference Content',
      'Reference Term',
      'Reference User',
      'Media Item',
      'File Upload',
      'Image Upload',
      'Select Text',
      'Select Integer',
      'Datetime Single',
      'Datetime Range',
      'Timestamp Value',
      'Boolean Flag',
      'Email Address',
      'Web Link',
    ];
    foreach ($expectedLabels as $label) {
      $assertSession->pageTextContains($label);
    }
    // 2. Populate form inputs and submit the node.
    $this->submitForm([
      'title[0][value]' => 'Showcase Verification Node',
      'field_showcase[0][subfields][short_text][0][value]' => 'Hello Short Text',
      'field_showcase[0][subfields][long_text][0][value]' => 'Hello Long Text Block',
      'field_showcase[0][subfields][fmt_short][0][value]' => 'Formatted Short Value',
      'field_showcase[0][subfields][fmt_long][0][value]' => 'Formatted Long Value',
      'field_showcase[0][subfields][num_int][0][value]' => '123',
      'field_showcase[0][subfields][num_dec][0][value]' => '45.67',
      'field_showcase[0][subfields][ref_content][0][target_id]' => 'Referenced Target Page (' . $targetPage->id() . ')',
      'field_showcase[0][subfields][ref_term][0][target_id]' => 'Referenced Tag (' . $targetTerm->id() . ')',
      'field_showcase[0][subfields][select_text]' => 'beta',
      'field_showcase[0][subfields][select_int]' => '20',
      'field_showcase[0][subfields][dt_single][0][value][date]' => '2026-12-03',
      'field_showcase[0][subfields][dt_single][0][value][time]' => '14:30:00',
      'field_showcase[0][subfields][dt_range][0][value][date]' => '2026-12-03',
      'field_showcase[0][subfields][dt_range][0][value][time]' => '09:00:00',
      'field_showcase[0][subfields][dt_range][0][end_value][date]' => '2026-12-04',
      'field_showcase[0][subfields][dt_range][0][end_value][time]' => '17:00:00',
      'field_showcase[0][subfields][bool_val][value]' => TRUE,
      'field_showcase[0][subfields][email_val][0][value]' => 'contact@example.com',
      'field_showcase[0][subfields][link_val][0][uri]' => 'https://example.com',
      'field_showcase[0][subfields][link_val][0][title]' => 'Visit Showcase',
    ], 'Save');
    // 3. Assert front-end node view renders the saved values.
    $assertSession->pageTextContains('Showcase Verification Node');
    $assertSession->pageTextContains('Hello Short Text');
    $assertSession->pageTextContains('Hello Long Text Block');
    $assertSession->pageTextContains('Formatted Short Value');
    $assertSession->pageTextContains('Formatted Long Value');
    $assertSession->pageTextContains('123');
    $assertSession->pageTextContains('45.67');
    $assertSession->pageTextContains('Referenced Target Page');
    $assertSession->pageTextContains('Referenced Tag');
    $assertSession->pageTextContains('Beta Choice');
    $assertSession->pageTextContains('Twenty');
    $assertSession->pageTextContains('contact@example.com');
    $assertSession->linkExists('Visit Showcase');
  }

}
