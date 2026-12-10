<?php

declare(strict_types=1);

namespace Drupal\combi_grp;

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\field\Entity\FieldConfig;

/**
 * Defines an interface for managing composite field schemas, trees, and storage.
 */
interface CombiGrpFieldTreeManagerInterface {

  /**
   * Builds a Drupal Schema API definition from normalized subfield definitions.
   *
   * @param array $subfields
   *   An associative array of subfield configurations keyed by machine name,
   *   with `nested_subfields` expanded for nested composite fields.
   * @param string $prefix
   *   Internal column prefix used during recursive traversal.
   *
   * @return array
   *   A Drupal Schema API array containing 'columns' and 'indexes' keys.
   */
  public function buildDynamicSchema(array $subfields, string $prefix = ''): array;

  /**
   * Builds TypedData property definitions for all leaf subfields.
   *
   * @param array $subfields
   *   An associative array of subfield configurations keyed by machine name.
   * @param string $prefix
   *   Internal property prefix used during recursive traversal.
   *
   * @return \Drupal\Core\TypedData\DataDefinitionInterface[]
   *   An associative array of data definitions keyed by prefixed property name.
   */
  public function buildDynamicProperties(array $subfields, string $prefix = ''): array;

  /**
   * Flattens hierarchical field trees into typed SQL row records.
   *
   * @param array $trees
   *   An indexed list of root tree arrays, each keyed by subfield machine name.
   * @param array $subfields
   *   An associative array of subfield configurations keyed by machine name.
   *
   * @return array
   *   An indexed array of row value arrays ready for Field API storage.
   */
  public function flattenTreesToRows(array $trees, array $subfields): array;

  /**
   * Reconstructs nested field value trees from stored SQL rows.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface $items
   *   The field item list containing stored composite field rows.
   * @param array $subfields
   *   An associative array of subfield configurations keyed by machine name.
   *
   * @return array
   *   An indexed list of reconstructed root tree arrays.
   */
  public function buildTreesFromList(FieldItemListInterface $items, array $subfields): array;

  /**
   * Creates an in-memory BaseFieldDefinition for hydrating a subfield.
   *
   * @param string $subfieldName
   *   The machine name of the subfield.
   * @param array $subfieldConfig
   *   The normalized subfield configuration array.
   *
   * @return \Drupal\Core\Field\BaseFieldDefinition
   *   The configured base field definition.
   */
  public function createSubfieldStorageDefinition(string $subfieldName, array $subfieldConfig): BaseFieldDefinition;

  /**
   * Creates an unsaved FieldConfig entity for native settings forms.
   *
   * @param string $subfieldName
   *   The machine name of the subfield.
   * @param array $subfieldConfig
   *   The normalized subfield configuration array.
   * @param string $targetEntityType
   *   The target entity type ID (defaults to 'node').
   *
   * @return \Drupal\field\Entity\FieldConfig
   *   An unsaved FieldConfig entity wrapping an unsaved FieldStorageConfig.
   */
  public function createInMemoryFieldConfig(string $subfieldName, array $subfieldConfig, string $targetEntityType = 'node'): FieldConfig;

  /**
   * Synchronizes SQL columns across all attached storages of a derivative type.
   *
   * @param string $derivativeType
   *   The full derivative field type ID (e.g., 'combi_field:hero_section').
   */
  public function syncAttachedFieldStorage(string $derivativeType): void;

  /**
   * Checks whether attaching a child node under a parent would create a cycle.
   *
   * @param string $parentId
   *   The machine name of the target parent composite field.
   * @param string $candidateChildId
   *   The machine name of the candidate child composite field.
   * @param callable $childrenResolver
   *   A callback `fn(string $id): string[]` returning direct child IDs.
   *
   * @return bool
   *   TRUE if adding the child would introduce a circular dependency, FALSE
   *   otherwise.
   */
  public function wouldCreateCycle(string $parentId, string $candidateChildId, callable $childrenResolver): bool;

  /**
   * Calculates the maximum subtree nesting depth starting at a given node.
   *
   * @param string $nodeId
   *   The machine name of the root node to measure.
   * @param callable $childrenResolver
   *   A callback `fn(string $id): string[]` returning direct child IDs.
   *
   * @return int
   *   The maximum depth of the subtree (1 for a leaf group with no nested
   *   composite children).
   */
  public function getSubtreeDepth(string $nodeId, callable $childrenResolver): int;

}
