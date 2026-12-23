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
   * @return string[]
   */
  public function getFieldNamesForSubgroup(string $bundle, string $subgroupMachineName): array;

  /**
   * @return int[]
   */
  public function getLevelsForField(FieldConfigInterface $fieldConfig): array;

  /**
   * @return string[]
   */
  public function getSubgroupsForField(FieldConfigInterface $fieldConfig): array;

  /**
   * @param int[] $levels
   */
  public function assignFieldToLevels(FieldConfigInterface $fieldConfig, array $levels): void;

  /**
   * @param string[] $subgroups
   */
  public function assignFieldToSubgroups(FieldConfigInterface $fieldConfig, array $subgroups): void;

  /**
   *
   */
  public function isFieldActiveAtLevel(FieldConfigInterface $fieldConfig, int $level): bool;

  /**
   *
   */
  public function isFieldActiveInSubgroup(FieldConfigInterface $fieldConfig, string $subgroupMachineName): bool;

  /**
   * Assigns a field on a combi_grp bundle to a specific subgroup machine name.
   */
  public function assignFieldToSubgroup(string $bundleId, string $fieldName, string $subgroupMachineName): void;

}
