<?php

declare(strict_types=1);

namespace Drupal\Tests\combi_field\Kernel;

use Drupal\entity_test\Entity\EntityTestBundle;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests automatic bundle permission rules when new bundles are created.
 */
#[Group('combi_field')]
#[RunTestsInSeparateProcesses]
final class CombiFieldAutoAllowBundleTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'entity_test',
    'combi_grp',
    'combi_field',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('entity_test_with_bundle');
    $this->installConfig(['system', 'field', 'node', 'combi_field']);

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
  }

  /**
   * Tests that unrestricted settings remain untouched on bundle creation.
   */
  public function testUnrestrictedModeRemainsEmpty(): void {
    $this->config('combi_field.settings')
      ->set('allowed_entity_bundles', [])
      ->set('auto_allow_new_content_types', TRUE)
      ->set('auto_allow_new_bundle_types', TRUE)
      ->save();

    NodeType::create(['type' => 'page', 'name' => 'Basic Page'])->save();

    $allowed = $this->config('combi_field.settings')->get('allowed_entity_bundles');
    $this->assertSame([], $allowed);

    /** @var \Drupal\combi_field\Service\CombiFieldDiscoveryInterface $discovery */
    $discovery = $this->container->get('combi_field.discovery');
    $this->assertTrue($discovery->isBundleAllowed('node', 'page'));
  }

  /**
   * Tests that new bundles stay blocked when restricted and auto-allow is off.
   */
  public function testRestrictedModeBlocksNewBundleWhenAutoAllowDisabled(): void {
    $this->config('combi_field.settings')
      ->set('allowed_entity_bundles', ['node' => ['article' => 'article']])
      ->set('auto_allow_new_content_types', FALSE)
      ->set('auto_allow_new_bundle_types', FALSE)
      ->set('auto_allow_entity_types', [])
      ->save();

    NodeType::create(['type' => 'page', 'name' => 'Basic Page'])->save();

    /** @var \Drupal\combi_field\Service\CombiFieldDiscoveryInterface $discovery */
    $discovery = $this->container->get('combi_field.discovery');
    $this->assertTrue($discovery->isBundleAllowed('node', 'article'));
    $this->assertFalse($discovery->isBundleAllowed('node', 'page'));
  }

  /**
   * Tests auto_allow_new_content_types only enables new Node bundles.
   */
  public function testAutoAllowNewContentTypes(): void {
    $this->config('combi_field.settings')
      ->set('allowed_entity_bundles', ['node' => ['article' => 'article']])
      ->set('auto_allow_new_content_types', TRUE)
      ->set('auto_allow_new_bundle_types', FALSE)
      ->set('auto_allow_entity_types', [])
      ->save();

    NodeType::create(['type' => 'landing_page', 'name' => 'Landing Page'])->save();
    EntityTestBundle::create(['id' => 'promo_box', 'label' => 'Promo Box'])->save();

    /** @var \Drupal\combi_field\Service\CombiFieldDiscoveryInterface $discovery */
    $discovery = $this->container->get('combi_field.discovery');
    $this->assertTrue($discovery->isBundleAllowed('node', 'landing_page'));
    $this->assertFalse($discovery->isBundleAllowed('entity_test_with_bundle', 'promo_box'));
  }

  /**
   * Tests per-entity-type and global bundle auto-allow settings.
   */
  public function testAutoAllowEntityTypesAndAllBundles(): void {
    $this->config('combi_field.settings')
      ->set('allowed_entity_bundles', ['node' => ['article' => 'article']])
      ->set('auto_allow_new_content_types', FALSE)
      ->set('auto_allow_new_bundle_types', FALSE)
      ->set('auto_allow_entity_types', ['entity_test_with_bundle'])
      ->save();

    EntityTestBundle::create(['id' => 'promo_box', 'label' => 'Promo Box'])->save();

    /** @var \Drupal\combi_field\Service\CombiFieldDiscoveryInterface $discovery */
    $discovery = $this->container->get('combi_field.discovery');
    $this->assertTrue($discovery->isBundleAllowed('entity_test_with_bundle', 'promo_box'));

    // Now test global auto_allow_new_bundle_types across any entity type.
    $this->config('combi_field.settings')
      ->set('auto_allow_entity_types', [])
      ->set('auto_allow_new_bundle_types', TRUE)
      ->save();

    NodeType::create(['type' => 'event', 'name' => 'Event'])->save();
    $this->assertTrue($discovery->isBundleAllowed('node', 'event'));
  }

}
