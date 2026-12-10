<?php

declare(strict_types=1);

namespace Drupal\combi_field;

/**
 *
 */
interface CombiFieldManagerInterface {

  /**
   *
   */
  public function getAllowedFieldTypes(?string $parentCombiTypeId = NULL): array;

  /**
   *
   */
  public function getExpandedSubfields(string $combiTypeId, array $visited = []): array;

  /**
   *
   */
  public function getSubtreeDepth(string $combiTypeId): int;

  /**
   *
   */
  public function getAncestorDepth(string $targetId): int;

  /**
   *
   */
  public function isBundleAllowed(string $entityTypeId, string $bundle): bool;

  /**
   *
   */
  public function wouldCreateCycle(string $parentId, string $candidateChildId): bool;

  /**
   *
   */
  public function createCombiFieldType(string $id, string $label, string $description = ''): CombiFieldTypeInterface;

  /**
   *
   */
  public function addSubfield(string $combiTypeId, string $subfieldName, string $fieldTypeId, array $options = [], string $parentPath = ''): void;

  /**
   *
   */
  public function attachToBundle(string $combiTypeId, string $entityTypeId, string $bundle, string $fieldName, string $label, int $cardinality = -1): void;

}
