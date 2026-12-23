<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Contract;

use Drupal\field\FieldConfigInterface;

/**
 *
 */
interface CombiGrpTypeBundleManagerInterface {

  /**
   * @param \Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition[] $levels
   */
  public function createBundle(string $id, string $label, array $levels = [], string $description = ''): CombiGrpTypeInterface;

  /**
   * Attaches a core/contrib field to a bundle and scopes it to specific levels.
   *
   * @param int[] $levels
   */
  public function attachFieldToBundle(
    string $bundle,
    string $fieldName,
    string $fieldType,
    string $label,
    array $levels,
    array $storageSettings = [],
    array $fieldSettings = [],
    int $cardinality = 1,
    bool $required = FALSE,
  ): FieldConfigInterface;

}
