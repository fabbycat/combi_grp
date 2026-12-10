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
 * Tests CombiFieldType creation, dynamic Schema API columns, and tree storage.
 *
 * @group combi_field
 */
#[Group('combi_field')]
#[RunTestsInSeparateProcesses]
final class CombiFieldKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'field_ui',
    'text',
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
    $this->installEntitySchema('entity_test');
    $this->installConfig(['field', 'text', 'combi_field']);

    // Allow text_long and link subfields in addition to default allowed types.
    $this->config('combi_field.settings')
      ->set('allowed_field_types', [
        'string' => 'string',
        'text_long' => 'text_long',
        'link' => 'link',
        'integer' => 'integer',
      ])
      ->save();

    $this->combiFieldManager = $this->container->get('combi_field.manager');
    $this->treeManager = $this->container->get('combi_grp.tree_manager');
  }

  /**
   * Tests cycle detection and maximum nesting depth enforcement.
   */
  public function testCycleAndDepthValidation(): void {
    $this->combiFieldManager->createCombiFieldType('level_one', 'Level 1');
    $this->combiFieldManager->createCombiFieldType('level_two', 'Level 2');
    $this->combiFieldManager->createCombiFieldType('level_three', 'Level 3');
    $this->combiFieldManager->createCombiFieldType('level_four', 'Level 4');

    // Nest level_two inside level_one, and level_three inside level_two.
    $this->combiFieldManager->addSubfield('level_one', 'child_two', 'combi_field:level_two');
    $this->combiFieldManager->addSubfield('level_two', 'child_three', 'combi_field:level_three');

    // Direct self-cycle must throw an exception.
    $this->expectException(\InvalidArgumentException::class);
    $this->combiFieldManager->addSubfield('level_one', 'self_loop', 'combi_field:level_one');
  }

  /**
   * Tests indirect circular references and max_depth boundaries.
   */
  public function testIndirectCycleAndMaxDepth(): void {
    $this->combiFieldManager->createCombiFieldType('parent_group', 'Parent');
    $this->combiFieldManager->createCombiFieldType('child_group', 'Child');
    $this->combiFieldManager->createCombiFieldType('grandchild_group', 'Grandchild');
    $this->combiFieldManager->createCombiFieldType('too_deep_group', 'Too Deep');

    $this->combiFieldManager->addSubfield('parent_group', 'child', 'combi_field:child_group');
    $this->combiFieldManager->addSubfield('child_group', 'grandchild', 'combi_field:grandchild_group');

    // Indirect cycle (grandchild -> parent) must be blocked.
    $this->assertTrue($this->combiFieldManager->wouldCreateCycle('grandchild_group', 'parent_group'));

    // Default max_depth is 3 (parent -> child -> grandchild). Adding a 4th level must fail.
    $this->expectException(\InvalidArgumentException::class);
    $this->combiFieldManager->addSubfield('grandchild_group', 'too_deep', 'combi_field:too_deep_group');
  }

  /**
   * Tests dynamic Schema API SQL columns and nested tree persistence.
   */
  public function testDynamicSqlSchemaAndTreePersistence(): void {
    // 1. Create a child Combi field (CTA Button).
    $this->combiFieldManager->createCombiFieldType('cta_button', 'CTA Button');
    $this->combiFieldManager->addSubfield('cta_button', 'label', 'string');
    $this->combiFieldManager->addSubfield('cta_button', 'cta_link', 'link');

    // 2. Create a parent Combi field (Hero Section) with text_long and repeating child buttons.
    $this->combiFieldManager->createCombiFieldType('hero_section', 'Hero Section');
    $this->combiFieldManager->addSubfield('hero_section', 'headline', 'string');
    $this->combiFieldManager->addSubfield('hero_section', 'body', 'text_long');
    $this->combiFieldManager->addSubfield('hero_section', 'buttons', 'combi_field:cta_button', [
      'cardinality' => -1,
    ]);

    // 3. Attach to entity_test bundle.
    $this->combiFieldManager->attachToBundle('hero_section', 'entity_test', 'entity_test', 'field_hero', 'Hero');

    // 4. Verify Drupal Schema API generated native SQL columns on entity_test__field_hero.
    $schema = $this->container->get('database')->schema();
    $this->assertTrue($schema->tableExists('entity_test__field_hero'));
    $this->assertTrue($schema->fieldExists('entity_test__field_hero', 'field_hero_headline_value'));
    $this->assertTrue($schema->fieldExists('entity_test__field_hero', 'field_hero_body_value'));
    $this->assertTrue($schema->fieldExists('entity_test__field_hero', 'field_hero_body_format'));
    $this->assertTrue($schema->fieldExists('entity_test__field_hero', 'field_hero_label_value'));
    $this->assertTrue($schema->fieldExists('entity_test__field_hero', 'field_hero_cta_link_uri'));

    // 5. Flatten a hierarchical tree (parent -> repeating child siblings) and save on an entity.
    $subfields = $this->combiFieldManager->getExpandedSubfields('hero_section');
    $inputTrees = [
      [
        'headline' => [
          ['value' => 'Welcome to Drupal 12'],
        ],
        'body' => [
          [
            'value' => '<p>Strongly typed composite field storage.</p>',
            'format' => 'plain_text',
          ],
        ],
        'buttons' => [
          [
            'label' => [['value' => 'Get Started']],
            'cta_link' => [['uri' => 'https://example.com/start', 'title' => 'Start']],
          ],
          [
            'label' => [['value' => 'Documentation']],
            'cta_link' => [['uri' => 'https://example.com/docs', 'title' => 'Docs']],
          ],
        ],
      ],
    ];

    $rows = $this->treeManager->flattenTreesToRows($inputTrees, $subfields);
    $entity = EntityTest::create([
      'name' => 'Hero Test Entity',
      'field_hero' => $rows,
    ]);
    $entity->save();

    // 6. Reload entity from database storage and verify reconstructed tree matches input.
    $this->container->get('entity_type.manager')->getStorage('entity_test')->resetCache([$entity->id()]);
    /** @var \Drupal\entity_test\Entity\EntityTest $reloaded */
    $reloaded = EntityTest::load($entity->id());
    $reconstructed = $this->treeManager->buildTreesFromList($reloaded->get('field_hero'), $subfields);

    $this->assertCount(1, $reconstructed);
    $this->assertSame('Welcome to Drupal 12', $reconstructed[0]['headline'][0]['value']);
    $this->assertSame('<p>Strongly typed composite field storage.</p>', $reconstructed[0]['body'][0]['value']);
    $this->assertCount(2, $reconstructed[0]['buttons']);
    $this->assertSame('Get Started', $reconstructed[0]['buttons'][0]['label'][0]['value']);
    $this->assertSame('https://example.com/docs', $reconstructed[0]['buttons'][1]['cta_link'][0]['uri']);
  }

  /**
   * Tests bundle restriction enforcement on attachToBundle().
   */
  public function testBundleRestriction(): void {
    $this->config('combi_field.settings')
      ->set('allowed_entity_bundles', [
        'node' => ['article' => 'article'],
      ])
      ->save();

    $this->combiFieldManager->createCombiFieldType('restricted_box', 'Restricted Box');
    $this->combiFieldManager->addSubfield('restricted_box', 'title', 'string');

    $this->expectException(\InvalidArgumentException::class);
    $this->combiFieldManager->attachToBundle('restricted_box', 'entity_test', 'entity_test', 'field_box', 'Box');
  }

}
