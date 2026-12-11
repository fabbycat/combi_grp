<?php

declare(strict_types=1);

namespace Drupal\combi_field;

use Drupal\combi_field\Service\CombiFieldBundleAttacherInterface;
use Drupal\combi_field\Service\CombiFieldDiscoveryInterface;
use Drupal\combi_field\Service\CombiFieldSubfieldBuilderInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Facade service for managing Combi field types, subfields, and attachment.
 *
 * Design Pattern: Facade.
 * Rather than holding all discovery, validation, and schema-attachment logic
 * in a single large class, CombiFieldManager acts as a stable public entry
 * point that delegates specialised tasks to focused collaborator services:
 * - CombiFieldDiscovery: Allowed field types, cycle detection, and depth
 *   checks.
 * - CombiFieldSubfieldBuilder: Validating and inserting subfields into config.
 * - CombiFieldBundleAttacher: Creating host FieldStorageConfig, FieldConfig,
 *   and default form/view display components.
 *
 * @see \Drupal\combi_field\CombiFieldManagerInterface
 * @see \Drupal\combi_field\Service\CombiFieldDiscoveryInterface
 * @see \Drupal\combi_field\Service\CombiFieldSubfieldBuilderInterface
 * @see \Drupal\combi_field\Service\CombiFieldBundleAttacherInterface
 */
final class CombiFieldManager implements CombiFieldManagerInterface {

  /**
   * Constructs a CombiFieldManager object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager used to load and save CombiFieldType config
   *   entities.
   * @param \Drupal\combi_field\Service\CombiFieldDiscoveryInterface $discovery
   *   The discovery service responsible for filtering allowed field types,
   *   checking bundle eligibility, and validating nesting depth/cycles.
   * @param \Drupal\combi_field\Service\CombiFieldSubfieldBuilderInterface $subfieldBuilder
   *   The builder service responsible for constructing and inserting new
   *   subfield or inline subgroup definitions.
   * @param \Drupal\combi_field\Service\CombiFieldBundleAttacherInterface $bundleAttacher
   *   The attacher service responsible for attaching a Combi field to a host
   *   entity bundle and configuring its form and view displays.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected CombiFieldDiscoveryInterface $discovery,
    protected CombiFieldSubfieldBuilderInterface $subfieldBuilder,
    protected CombiFieldBundleAttacherInterface $bundleAttacher,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getAllowedFieldTypes(?string $parentCombiTypeId = NULL): array {
    $discovery = $this->discovery;
    return $discovery->getAllowedFieldTypes($parentCombiTypeId);
  }

  /**
   * {@inheritdoc}
   */
  public function getExpandedSubfields(string $combiTypeId, array $visited = []): array {
    if (in_array($combiTypeId, $visited, TRUE)) {
      return [];
    }
    $visited[] = $combiTypeId;

    /** @var \Drupal\combi_field\CombiFieldTypeInterface|null $combiType */
    $combiType = $this->entityTypeManager->getStorage('combi_field_type')->load($combiTypeId);
    if (!$combiType) {
      return [];
    }

    return $this->expandSubfieldArray($combiType->getSubfields(), $visited);
  }

  /**
   * {@inheritdoc}
   */
  public function getSubtreeDepth(string $combiTypeId): int {
    return $this->discovery->getSubtreeDepth($combiTypeId);
  }

  /**
   * {@inheritdoc}
   */
  public function getAncestorDepth(string $targetId): int {
    return $this->discovery->getAncestorDepth($targetId);
  }

  /**
   * {@inheritdoc}
   */
  public function isBundleAllowed(string $entityTypeId, string $bundle): bool {
    return $this->discovery->isBundleAllowed($entityTypeId, $bundle);
  }

  /**
   * {@inheritdoc}
   */
  public function wouldCreateCycle(string $parentId, string $candidateChildId): bool {
    return $this->discovery->wouldCreateCycle($parentId, $candidateChildId);
  }

  /**
   * {@inheritdoc}
   */
  public function createCombiFieldType(string $id, string $label, string $description = ''): CombiFieldTypeInterface {
    $storage = $this->entityTypeManager->getStorage('combi_field_type');
    /** @var \Drupal\combi_field\CombiFieldTypeInterface $entity */
    $entity = $storage->load($id) ?? $storage->create([
      'id' => $id,
      'label' => $label,
      'description' => $description,
    ]);
    $entity->save();
    return $entity;
  }

  /**
   * {@inheritdoc}
   */
  public function addSubfield(string $combiTypeId, string $subfieldName, string $fieldTypeId, array $options = [], string $parentPath = ''): void {
    $this->subfieldBuilder->addSubfield($combiTypeId, $subfieldName, $fieldTypeId, $options, $parentPath);
  }

  /**
   * {@inheritdoc}
   */
  public function attachToBundle(string $combiTypeId, string $entityTypeId, string $bundle, string $fieldName, string $label, int $cardinality = -1): void {
    $this->bundleAttacher->attachToBundle($combiTypeId, $entityTypeId, $bundle, $fieldName, $label, $cardinality);
  }

  /**
   * Recursively expands inline combi_group wrappers and combi_field references.
   *
   * When a Combi field contains nested groups (combi_group) or references
   * another Combi field type (combi_field:*), the raw YAML config only stores
   * the immediate level. This helper resolves every nested level into a
   * 'nested_subfields' key so widgets, formatters, and SQL schema builders can
   * traverse the full tree in a single pass.
   *
   * @param array<string, mixed> $subfields
   *   The raw subfields array from a CombiFieldType entity or parent group.
   * @param string[] $visited
   *   An accumulator of CombiFieldType machine names already visited in the
   *   current recursion branch, used to guard against infinite loops.
   *
   * @return array<string, mixed>
   *   The expanded subfields tree, keyed by subfield machine name, with
   *   'nested_subfields' populated on all group and composite children.
   */
  protected function expandSubfieldArray(array $subfields, array $visited): array {
    $expanded = [];
    foreach ($subfields as $key => $subfield) {
      $name = (string) ($subfield['name'] ?? $key);
      $subfield['name'] = $name;
      if (($subfield['type'] ?? '') === 'combi_group') {
        $subfield['nested_subfields'] = $this->expandSubfieldArray($subfield['subfields'] ?? [], $visited);
      }
      elseif (str_starts_with((string) ($subfield['type'] ?? ''), 'combi_field:')) {
        $childTypeId = substr($subfield['type'], strlen('combi_field:'));
        $subfield['nested_subfields'] = $this->getExpandedSubfields($childTypeId, $visited);
      }
      $expanded[$name] = $subfield;
    }
    return $expanded;
  }

}
