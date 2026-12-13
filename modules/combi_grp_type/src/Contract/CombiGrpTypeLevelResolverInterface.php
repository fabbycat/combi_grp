<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Contract;

use Drupal\field\FieldConfigInterface;

/**
 *
 */
interface CombiGrpTypeLevelResolverInterface {

  /**
   * @return string[]
   */
  public function getFieldNamesForLevel(string $bundle, int $level): array;

  /**
   * @return int[]
   */
  public function getLevelsForField(FieldConfigInterface $fieldConfig): array;

  /**
   * @param int[] $levels
   */
  public function assignFieldToLevels(FieldConfigInterface $fieldConfig, array $levels): void;

  /**
   *
   */
  public function isFieldActiveAtLevel(FieldConfigInterface $fieldConfig, int $level): bool;

}
