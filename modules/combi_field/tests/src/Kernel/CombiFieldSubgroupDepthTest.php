<?php

declare(strict_types=1);

namespace Drupal\Tests\combi_field\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests multi-level subgroup nesting and max_depth configuration enforcement.
 */
#[Group('combi_field')]
#[RunTestsInSeparateProcesses]
final class CombiFieldSubgroupDepthTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'combi_grp',
    'combi_field',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installConfig(['system', 'field', 'combi_field']);

    $this->config('combi_field.settings')
      ->set('allowed_field_types', ['string' => 'string'])
      ->save();
  }

  /**
   * Tests building a 3-level subgroup hierarchy and blocking a 4th wrapper.
   */
  public function testThreeLevelHierarchyAndTableOperations(): void {
    $this->config('combi_field.settings')->set('max_depth', 3)->save();

    /** @var \Drupal\combi_field\CombiFieldManagerInterface $manager */
    $manager = $this->container->get('combi_field.manager');
    $type = $manager->createCombiFieldType('level_one', 'Level 1 Wrapper');

    // Level 1 leaf field + Level 2 subgroup wrapper.
    $manager->addSubfield('level_one', 'l1_title', 'string', ['label' => 'Level 1 Title']);
    $manager->addSubfield('level_one', 'level_two', 'combi_group', ['label' => 'Level 2 Wrapper']);

    // Level 2 leaf field + Level 3 subgroup wrapper.
    $manager->addSubfield('level_one', 'l2_title', 'string', ['label' => 'Level 2 Title'], 'level_two');
    $manager->addSubfield('level_one', 'level_three', 'combi_group', ['label' => 'Level 3 Wrapper'], 'level_two');

    // Level 3 leaf field succeeds.
    $manager->addSubfield('level_one', 'l3_title', 'string', ['label' => 'Level 3 Title'], 'level_two.level_three');

    // Verify table dropbutton operations: Level 2 allows both; Level 3 only allows Add field.
    /** @var \Drupal\combi_field\Service\CombiFieldManageFieldsTableBuilderInterface $tableBuilder */
    $tableBuilder = $this->container->get('combi_field.manage_fields_table_builder');
    // Reload the saved CombiFieldType entity so its updated subfields are present.
    /** @var \Drupal\combi_field\CombiFieldTypeInterface $type */
    $type = $this->container->get('entity_type.manager')->getStorage('combi_field_type')->load('level_one');

    /** @var \Drupal\combi_field\Service\CombiFieldManageFieldsTableBuilderInterface $tableBuilder */
    $tableBuilder = $this->container->get('combi_field.manage_fields_table_builder');
    $table = $tableBuilder->buildTable($type);
    $table = $tableBuilder->buildTable($type);

    $this->assertArrayHasKey('add_child', $table['level_two']['operations']['#links']);
    $this->assertArrayHasKey('add_subgroup', $table['level_two']['operations']['#links']);
    $this->assertArrayHasKey('add_child', $table['level_two__level_three']['operations']['#links']);
    $this->assertArrayNotHasKey('add_subgroup', $table['level_two__level_three']['operations']['#links']);

    // Attempting to add a Level 4 subgroup wrapper throws InvalidArgumentException.
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('exceeds max subgroup depth of 3');
    $manager->addSubfield('level_one', 'level_four', 'combi_group', ['label' => 'Level 4 Wrapper'], 'level_two.level_three');
  }

  /**
   * Tests that changing max_depth in settings dynamically alters allowed depth.
   */
  public function testVaryingMaxDepthSettings(): void {
    /** @var \Drupal\combi_field\CombiFieldManagerInterface $manager */
    $manager = $this->container->get('combi_field.manager');
    $manager->createCombiFieldType('depth_test', 'Depth Test');

    // 1. max_depth = 1 allows root leaf fields but blocks any subgroup wrapper.
    $this->config('combi_field.settings')->set('max_depth', 1)->save();
    $manager->addSubfield('depth_test', 'root_field', 'string');

    try {
      $manager->addSubfield('depth_test', 'blocked_l2', 'combi_group');
      $this->fail('Expected max_depth = 1 to block Level 2 subgroup.');
    }
    catch (\InvalidArgumentException $e) {
      $this->assertStringContainsString('exceeds max subgroup depth of 1', $e->getMessage());
    }

    // 2. max_depth = 2 allows Level 2 wrapper + leaf field, but blocks Level 3 wrapper.
    $this->config('combi_field.settings')->set('max_depth', 2)->save();
    $manager->addSubfield('depth_test', 'l2_group', 'combi_group');
    $manager->addSubfield('depth_test', 'l2_field', 'string', [], 'l2_group');

    try {
      $manager->addSubfield('depth_test', 'blocked_l3', 'combi_group', [], 'l2_group');
      $this->fail('Expected max_depth = 2 to block Level 3 subgroup.');
    }
    catch (\InvalidArgumentException $e) {
      $this->assertStringContainsString('exceeds max subgroup depth of 2', $e->getMessage());
    }

    // 3. max_depth = 0 (unlimited) allows deep nesting without restriction.
    $this->config('combi_field.settings')->set('max_depth', 0)->save();
    $manager->addSubfield('depth_test', 'l3_group', 'combi_group', [], 'l2_group');
    $manager->addSubfield('depth_test', 'l4_group', 'combi_group', [], 'l2_group.l3_group');
    $manager->addSubfield('depth_test', 'l4_field', 'string', [], 'l2_group.l3_group.l4_group');

    $expanded = $manager->getExpandedSubfields('depth_test');
    $this->assertArrayHasKey('l4_field', $expanded['l2_group']['nested_subfields']['l3_group']['nested_subfields']['l4_group']['nested_subfields']);
  }

}
