<?php

declare(strict_types=1);

namespace Drupal\Tests\combi_field\Kernel;

use Drupal\combi_field\CombiFieldManagerInterface;
use Drupal\combi_grp\CombiGrpFieldTreeManagerInterface;
use Drupal\Core\Field\FieldException;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests parent_id subgroup traversal, column sharing, and 64-char SQL guards.
 */
#[Group('combi_field')]
#[RunTestsInSeparateProcesses]
final class CombiFieldSubgroupTraversalTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'link',
    'entity_test',
    'combi_grp',
    'combi_field',
  ];
/**
 *
 */
  protected CombiFieldManagerInterface $combiFieldManager;

  /**
   *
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

    $this->config('combi_field.settings')
      ->set('max_depth', 5)
      ->set('allowed_field_types', [
        'string' => 'string',
        'integer' => 'integer',
        'link' => 'link',
      ])
      ->save();

    $this->combiFieldManager = $this->container->get('combi_field.manager');
    $this->treeManager = $this->container->get('combi_grp.tree_manager');
  }

  /**
   * Tests 3-level nested subgroups with colliding 'title' names via parent_id.
   */
  public function testDeepSubgroupTraversalAndColumnSharing(): void {
    // Level 3: Action button ('cta') with 'title' (string) + 'link' (link).
    $this->combiFieldManager->createCombiFieldType('cta', 'CTA');
    $this->combiFieldManager->addSubfield('cta', 'title', 'string');
    $this->combiFieldManager->addSubfield('cta', 'link', 'link');

    // Level 2: Card ('card') with its own 'title' (string) + repeating 'actions' (cta).
    $this->combiFieldManager->createCombiFieldType('card', 'Card');
    $this->combiFieldManager->addSubfield('card', 'title', 'string');
    $this->combiFieldManager->addSubfield('card', 'actions', 'combi_field:cta', [
      'cardinality' => -1,
    ]);

    // Level 1: Hero ('hero') with its own 'title' (string) + repeating 'cards' (card).
    $this->combiFieldManager->createCombiFieldType('hero', 'Hero');
    $this->combiFieldManager->addSubfield('hero', 'title', 'string');
    $this->combiFieldManager->addSubfield('hero', 'cards', 'combi_field:card', [
      'cardinality' => -1,
    ]);

    $this->combiFieldManager->attachToBundle('hero', 'entity_test', 'entity_test', 'field_hero', 'Hero');

    // Verify SQL columns are short {subfield}_{property} without ancestor paths.
    $schema = $this->container->get('database')->schema();
    $this->assertTrue($schema->fieldExists('entity_test__field_hero', 'field_hero_title_value'));
    $this->assertTrue($schema->fieldExists('entity_test__field_hero', 'field_hero_link_uri'));
    $this->assertFalse($schema->fieldExists('entity_test__field_hero', 'field_hero_cards__actions__link__uri'));

    // Save a 3-level nested tree where 'title' appears at all 3 levels.
    $subfields = $this->combiFieldManager->getExpandedSubfields('hero');
    $trees = [
      [
        'title' => [['value' => 'Hero Level Title']],
        'cards' => [
          [
            'title' => [['value' => 'Card 1 Title']],
            'actions' => [
              [
                'title' => [['value' => 'Action 1A']],
                'link' => [['uri' => 'https://example.com/1a', 'title' => 'Go 1A']],
              ],
              [
                'title' => [['value' => 'Action 1B']],
                'link' => [['uri' => 'https://example.com/1b', 'title' => 'Go 1B']],
              ],
            ],
          ],
          [
            'title' => [['value' => 'Card 2 Title']],
            'actions' => [
              [
                'title' => [['value' => 'Action 2A']],
                'link' => [['uri' => 'https://example.com/2a', 'title' => 'Go 2A']],
              ],
            ],
          ],
        ],
      ],
    ];

    $entity = EntityTest::create([
      'name' => 'Nested Hero',
      'field_hero' => $this->treeManager->flattenTreesToRows($trees, $subfields),
    ]);
    $entity->save();

    $this->container->get('entity_type.manager')->getStorage('entity_test')->resetCache([$entity->id()]);
    /** @var \Drupal\entity_test\Entity\EntityTest $reloaded */
    $reloaded = EntityTest::load($entity->id());
    $loadedTrees = $this->treeManager->buildTreesFromList($reloaded->get('field_hero'), $subfields);

    $this->assertSame('Hero Level Title', $loadedTrees[0]['title'][0]['value']);
    $this->assertSame('Card 1 Title', $loadedTrees[0]['cards'][0]['title'][0]['value']);
    $this->assertSame('Action 1A', $loadedTrees[0]['cards'][0]['actions'][0]['title'][0]['value']);
    $this->assertSame('https://example.com/1b', $loadedTrees[0]['cards'][0]['actions'][1]['link'][0]['uri']);
    $this->assertSame('Card 2 Title', $loadedTrees[0]['cards'][1]['title'][0]['value']);
    $this->assertSame('Action 2A', $loadedTrees[0]['cards'][1]['actions'][0]['title'][0]['value']);
  }

  /**
   * Tests that FieldStorageConfig presave blocks SQL columns > 64 characters.
   */
  public function testOverlongSqlColumnThrowsFieldException(): void {
    $this->combiFieldManager->createCombiFieldType('long_sub', 'Long Subfield');
    $this->combiFieldManager->addSubfield('long_sub', 'very_long_subfield_identifier_name', 'string');

    $this->expectException(FieldException::class);
    $this->expectExceptionMessage('exceeds MySQL\'s 64-character identifier limit');

    // 32-char parent field name + 35-char subfield suffix = 67 chars (> 64).
    $this->combiFieldManager->attachToBundle(
      'long_sub',
      'entity_test',
      'entity_test',
      'field_thirty_two_char_field_name',
      'Overlong Field'
    );
  }

}
