<?php

declare(strict_types=1);

namespace Drupal\combi_field\Service;

use Drupal\Core\Field\WidgetPluginManager;
use Drupal\combi_grp\CombiGrpFieldTreeManagerInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Discovers allowed field types and validates nesting depth and cycles.
 *
 * This service encapsulates all read-only discovery and graph-traversal rules
 * for Combi fields:
 * 1. Filters installed Drupal field type plugins against the site's
 *    'combi_field.settings:allowed_field_types' configuration.
 * 2. Synthesises a virtual 'media' field type preset backed by
 *    'entity_reference' when the Media module is enabled.
 * 3. Evaluates ancestor depth, subtree depth, and cycle detection so the
 *    subfield wizard only offers inline 'combi_group' wrappers and child
 *    'combi_field:*' derivatives that cannot form loops or exceed max_depth.
 * 4. Checks whether host entity bundles are permitted in
 *    'combi_field.settings:allowed_entity_bundles'.
 *
 * @see \Drupal\combi_field\Service\CombiFieldDiscoveryInterface
 * @see \Drupal\combi_field\CombiFieldManager
 * @see \Drupal\combi_grp\CombiGrpFieldTreeManagerInterface
 */
final class CombiFieldDiscovery implements CombiFieldDiscoveryInterface {

  use StringTranslationTrait;

  /**
   * Constructs a CombiFieldDiscovery service.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager used to load CombiFieldType config entities when
   *   traversing parent/child relationships.
   * @param \Drupal\Core\Field\FieldTypePluginManagerInterface $fieldTypeManager
   *   The field type plugin manager used to retrieve all registered Drupal
   *   core, contrib, and derivative field type definitions.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory used to read 'combi_field.settings' for
   *   allowed field types, allowed bundles, and max_depth limits.
   * @param \Drupal\combi_grp\CombiGrpFieldTreeManagerInterface $treeManager
   *   The shared tree manager providing generic cycle detection and subtree
   *   depth calculation across composite field graphs.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler used to check whether optional modules such as
   *   'media' are installed.
   * @param \Drupal\Core\Field\WidgetPluginManager $widgetManager
   *   The field widget plugin manager used to check whether
   *   'media_library_widget' is available for the virtual Media preset.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected FieldTypePluginManagerInterface $fieldTypeManager,
    protected ConfigFactoryInterface $configFactory,
    protected CombiGrpFieldTreeManagerInterface $treeManager,
    protected ModuleHandlerInterface $moduleHandler,
    #[Autowire(service: 'plugin.manager.field.widget')]
    protected WidgetPluginManager $widgetManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getAllowedFieldTypes(?string $parentCombiTypeId = NULL): array {
    $config = $this->configFactory->get('combi_field.settings');
    $allowed = $config->get('allowed_field_types') ?? [];
    $maxDepth = (int) ($config->get('max_depth') ?? 3);

    $definitions = $this->fieldTypeManager->getDefinitions();
    $filtered = array_intersect_key($definitions, array_filter($allowed));

    if (!empty($allowed['media']) && $this->moduleHandler->moduleExists('media') && isset($definitions['entity_reference'])) {
      $filtered['media'] = $this->buildMediaPreset($definitions['entity_reference']);
    }

    if ($parentCombiTypeId !== NULL && $maxDepth !== 1) {
      $this->appendNestedFieldTypes($filtered, $definitions, $parentCombiTypeId, $maxDepth);
    }

    return $filtered;
  }

  /**
   * {@inheritdoc}
   */
  public function isBundleAllowed(string $entityTypeId, string $bundle): bool {
    $allowed = $this->configFactory->get('combi_field.settings')->get('allowed_entity_bundles') ?? [];
    if (empty($allowed)) {
      return TRUE;
    }
    return isset($allowed[$entityTypeId][$bundle]);
  }

  /**
   * {@inheritdoc}
   */
  public function wouldCreateCycle(string $parentCombiTypeId, string $candidateChildId): bool {
    return $this->treeManager->wouldCreateCycle(
      $parentCombiTypeId,
      $candidateChildId,
      fn(string $id): array => $this->resolveChildIds($id)
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getAncestorDepth(string $combiTypeId): int {
    $all = $this->entityTypeManager->getStorage('combi_field_type')->loadMultiple();
    $maxParent = 0;

    foreach ($all as $candidateParent) {
      /** @var \Drupal\combi_field\CombiFieldTypeInterface $candidateParent */
      foreach ($candidateParent->getSubfields() as $subfield) {
        if ($subfield['type'] === 'combi_field:' . $combiTypeId) {
          $maxParent = max($maxParent, 1 + $this->getAncestorDepth($candidateParent->id()));
        }
      }
    }

    return $maxParent;
  }

  /**
   * {@inheritdoc}
   */
  public function getSubtreeDepth(string $combiTypeId): int {
    return $this->treeManager->getSubtreeDepth(
      $combiTypeId,
      fn(string $id): array => $this->resolveChildIds($id)
    );
  }

  /**
   * Builds the virtual 'media' preset definition from 'entity_reference'.
   *
   * Drupal core implements Media fields as 'entity_reference' fields targeting
   * 'media'. This helper synthesises a standalone 'media' option in the wizard
   * pre-configured with Media Library widget and rendered entity formatter.
   *
   * @param array<string, mixed> $entityRefDef
   *   The base 'entity_reference' field type plugin definition.
   *
   * @return array<string, mixed>
   *   The augmented plugin definition array for the virtual 'media' type.
   */
  protected function buildMediaPreset(array $entityRefDef): array {
    return [
      'id' => 'media',
      'label' => $this->t('Media'),
      'description' => $this->t('Reference existing media items or upload new ones via Media Library.'),
      'category' => 'general',
      'weight' => -5,
      'provider' => 'media',
      'default_widget' => $this->widgetManager->hasDefinition('media_library_widget')
        ? 'media_library_widget'
        : 'entity_reference_autocomplete',
      'default_formatter' => 'entity_reference_entity_view',
    ] + $entityRefDef;
  }

  /**
   * Appends eligible 'combi_group' and 'combi_field:*' types to $filtered.
   *
   * Evaluates ancestor depth, candidate subtree depth, and cycle detection so
   * the wizard only presents nested types that cannot violate max_depth or
   * create circular references.
   *
   * @param array<string, array<string, mixed>> $filtered
   *   The allowed field definitions array, modified in place by reference.
   * @param array<string, array<string, mixed>> $definitions
   *   All available field type plugin definitions from FieldTypePluginManager.
   * @param string $parentCombiTypeId
   *   The machine name of the parent CombiFieldType being configured.
   * @param int $maxDepth
   *   The maximum allowed nesting depth from settings (0 means unlimited).
   */
  protected function appendNestedFieldTypes(array &$filtered, array $definitions, string $parentCombiTypeId, int $maxDepth): void {
    $ancestorDepth = $this->getAncestorDepth($parentCombiTypeId);
    if ($maxDepth === 0 || ($ancestorDepth + 1) < $maxDepth) {
      $filtered['combi_group'] = [
        'id' => 'combi_group',
        'label' => $this->t('Subgroup'),
        'description' => $this->t('A nested group wrapper that holds child subfields.'),
        'category' => 'general',
        'weight' => -10,
      ];
    }

    foreach ($definitions as $pluginId => $definition) {
      $pluginId = (string) $pluginId;
      if (!str_starts_with($pluginId, 'combi_field:')) {
        continue;
      }
      $candidateChildId = substr($pluginId, strlen('combi_field:'));
      if ($this->wouldCreateCycle($parentCombiTypeId, $candidateChildId)) {
        continue;
      }
      if ($maxDepth > 0 && ($ancestorDepth + 1 + $this->getSubtreeDepth($candidateChildId)) > $maxDepth) {
        continue;
      }
      $filtered[$pluginId] = $definition;
    }
  }

  /**
   * Resolves direct child composite IDs and virtual inline subgroup IDs.
   *
   * Supports both top-level CombiFieldType IDs (e.g. 'hero_section') and
   * double-colon virtual subgroup paths (e.g. 'hero_section::cta_group') so
   * the generic tree manager can traverse inline groups and external Combi
   * references uniformly.
   *
   * @param string $id
   *   A CombiFieldType ID or a virtual 'typeId::group1::group2' path.
   *
   * @return string[]
   *   A list of child node identifiers for depth and cycle graph traversal.
   */
  protected function resolveChildIds(string $id): array {
    $parts = explode('::', $id);
    $typeId = array_shift($parts);

    /** @var \Drupal\combi_field\CombiFieldTypeInterface|null $entity */
    $entity = $this->entityTypeManager->getStorage('combi_field_type')->load($typeId);
    if (!$entity) {
      return [];
    }

    $subfields = $this->walkSubgroupPath($entity->getSubfields(), $parts);
    if ($subfields === NULL) {
      return [];
    }

    $children = [];
    foreach ($subfields as $subfield) {
      $type = (string) ($subfield['type'] ?? '');
      if ($type === 'combi_group') {
        $children[] = $id . '::' . $subfield['name'];
      }
      elseif (str_starts_with($type, 'combi_field:')) {
        $children[] = substr($type, strlen('combi_field:'));
      }
    }

    return $children;
  }

  /**
   * Walks nested 'combi_group' segments and returns the target subfields array.
   *
   * @param array<string, mixed> $subfields
   *   The starting subfields array from the root CombiFieldType entity.
   * @param string[] $segments
   *   Ordered list of inline subgroup machine names to traverse.
   *
   * @return array<string, mixed>|null
   *   The subfields array inside the target subgroup, or NULL if any segment
   *   in the path does not exist or is not a 'combi_group'.
   */
  protected function walkSubgroupPath(array $subfields, array $segments): ?array {
    foreach ($segments as $segment) {
      $found = NULL;
      foreach ($subfields as $item) {
        if (($item['name'] ?? '') === $segment && ($item['type'] ?? '') === 'combi_group') {
          $found = $item['subfields'] ?? [];
          break;
        }
      }
      if ($found === NULL) {
        return NULL;
      }
      $subfields = $found;
    }
    return $subfields;
  }

}
