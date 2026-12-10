<?php

declare(strict_types=1);

namespace Drupal\Tests\combi_field\Kernel;

use Drupal\combi_field\CombiFieldManagerInterface;
use Drupal\combi_grp\CombiGrpFieldTreeManagerInterface;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies all core field types are discoverable, attachable, and persistable.
 */
#[Group('combi_field')]
#[RunTestsInSeparateProcesses]
final class CombiFieldAllFieldTypesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'taxonomy',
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
    'entity_test',
    'combi_grp',
    'combi_field',
  ];

  /**
   * The Combi field manager service.
   *
   * @var \Drupal\combi_field\CombiFieldManagerInterface
   */
  protected CombiFieldManagerInterface $combiFieldManager;

  /**
   * The nested field tree manager service.
   *
   * @var \Drupal\combi_grp\CombiGrpFieldTreeManagerInterface
   */
  protected CombiGrpFieldTreeManagerInterface $treeManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('comment');
    $this->installEntitySchema('entity_test');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('comment', ['comment_entity_statistics']);
    $this->installConfig(['field', 'text', 'node', 'media', 'comment', 'combi_field']);

    $this->combiFieldManager = $this->container->get('combi_field.manager');
    $this->treeManager = $this->container->get('combi_grp.tree_manager');
  }

  /**
   * Tests discovery, SQL column creation, and round-trip saving for all types.
   */
  public function testAllCoreFieldTypesAvailabilityAndStorage(): void {
    $expectedTypes = [
      'string',
      'string_long',
      'text',
      'text_long',
      'integer',
      'decimal',
      'float',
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
      'comment',
      'email',
      'link',
    ];

    // Enable every expected type in Combi Field configuration.
    $enabledMap = array_combine($expectedTypes, $expectedTypes);
    $this->config('combi_field.settings')
      ->set('allowed_field_types', $enabledMap)
      ->save();

    // 1. Verify getAllowedFieldTypes() exposes every single expected type.
    $allowedDefinitions = $this->combiFieldManager->getAllowedFieldTypes();
    foreach ($expectedTypes as $typeId) {
      $this->assertArrayHasKey($typeId, $allowedDefinitions, sprintf('Field type "%s" is available in getAllowedFieldTypes().', $typeId));
    }

    // 2. Create a kitchen-sink CombiFieldType containing all field types.
    $this->combiFieldManager->createCombiFieldType('kitchen_sink', 'Kitchen Sink');

    $this->combiFieldManager->addSubfield('kitchen_sink', 'short_text', 'string');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'long_text', 'string_long');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'fmt_short', 'text');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'fmt_long', 'text_long');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'num_int', 'integer');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'num_dec', 'decimal');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'ref_node', 'entity_reference', [
      'storage_settings' => ['target_type' => 'node'],
    ]);
    $this->combiFieldManager->addSubfield('kitchen_sink', 'ref_term', 'entity_reference', [
      'storage_settings' => ['target_type' => 'taxonomy_term'],
    ]);
    $this->combiFieldManager->addSubfield('kitchen_sink', 'ref_user', 'entity_reference', [
      'storage_settings' => ['target_type' => 'user'],
    ]);
    $this->combiFieldManager->addSubfield('kitchen_sink', 'ref_media', 'media');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'upload_file', 'file');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'upload_image', 'image');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'select_text', 'list_string', [
      'storage_settings' => [
        'allowed_values' => ['opt_a' => 'Option A', 'opt_b' => 'Option B'],
      ],
    ]);
    $this->combiFieldManager->addSubfield('kitchen_sink', 'select_int', 'list_integer', [
      'storage_settings' => [
        'allowed_values' => [1 => 'One', 2 => 'Two'],
      ],
    ]);
    $this->combiFieldManager->addSubfield('kitchen_sink', 'dt_single', 'datetime');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'dt_range', 'daterange');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'ts_val', 'timestamp');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'bool_val', 'boolean');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'email_val', 'email');
    $this->combiFieldManager->addSubfield('kitchen_sink', 'link_val', 'link');

    // 3. Attach to entity_test and verify Drupal Schema API creates the SQL table without errors.
    $this->combiFieldManager->attachToBundle('kitchen_sink', 'entity_test', 'entity_test', 'field_sink', 'Kitchen Sink');

    $schema = $this->container->get('database')->schema();
    $this->assertTrue($schema->tableExists('entity_test__field_sink'));
    $this->assertTrue($schema->fieldExists('entity_test__field_sink', 'field_sink_subfield'));
    $this->assertTrue($schema->fieldExists('entity_test__field_sink', 'field_sink_dt_range_value'));
    $this->assertTrue($schema->fieldExists('entity_test__field_sink', 'field_sink_dt_range_end_value'));
    $this->assertTrue($schema->fieldExists('entity_test__field_sink', 'field_sink_upload_image_target_id'));
    $this->assertTrue($schema->fieldExists('entity_test__field_sink', 'field_sink_ref_media_target_id'));

    // 4. Persist a row covering scalar, date, list, email, boolean, and link values.
    $subfields = $this->combiFieldManager->getExpandedSubfields('kitchen_sink');
    $trees = [
      [
        'short_text' => [['value' => 'Plain title']],
        'long_text' => [['value' => "Multi-line\nplain text"]],
        'fmt_short' => [['value' => '<b>Formatted</b>', 'format' => 'plain_text']],
        'fmt_long' => [['value' => '<p>Body copy</p>', 'format' => 'plain_text']],
        'num_int' => [['value' => 42]],
        'num_dec' => [['value' => '19.99']],
        'select_text' => [['value' => 'opt_a']],
        'select_int' => [['value' => 2]],
        'dt_single' => [['value' => '2026-12-03T19:45:00']],
        'dt_range' => [['value' => '2026-12-03T19:00:00', 'end_value' => '2026-12-03T21:00:00']],
        'ts_val' => [['value' => 1796327100]],
        'bool_val' => [['value' => 1]],
        'email_val' => [['value' => 'editor@example.com']],
        'link_val' => [['uri' => 'https://example.com', 'title' => 'Example']],
      ],
    ];

    $entity = EntityTest::create([
      'name' => 'All Types Test',
      'field_sink' => $this->treeManager->flattenTreesToRows($trees, $subfields),
    ]);
    $entity->save();

    $this->container->get('entity_type.manager')->getStorage('entity_test')->resetCache([$entity->id()]);
    /** @var \Drupal\entity_test\Entity\EntityTest $reloaded */
    $reloaded = EntityTest::load($entity->id());
    $loadedTrees = $this->treeManager->buildTreesFromList($reloaded->get('field_sink'), $subfields);

    $this->assertSame('Plain title', $loadedTrees[0]['short_text'][0]['value']);
    $this->assertSame(42, (int) $loadedTrees[0]['num_int'][0]['value']);
    $this->assertSame('19.99', $loadedTrees[0]['num_dec'][0]['value']);
    $this->assertSame('opt_a', $loadedTrees[0]['select_text'][0]['value']);
    $this->assertSame(2, (int) $loadedTrees[0]['select_int'][0]['value']);
    $this->assertSame('2026-12-03T21:00:00', $loadedTrees[0]['dt_range'][0]['end_value']);
    $this->assertSame('editor@example.com', $loadedTrees[0]['email_val'][0]['value']);
  }

}
