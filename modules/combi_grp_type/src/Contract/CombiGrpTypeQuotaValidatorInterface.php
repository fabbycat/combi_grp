<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Contract;

/**
 *
 */
interface CombiGrpTypeQuotaValidatorInterface {

  /**
   *
   */
  public function canAddSubgroup(string $bundleId, string $parentSubgroup = 'root'): bool;

  /**
   *
   */
  public function canAddSubgroupToLevel(string $bundle, int $parentLevel): bool;

  /**
   *
   */
  public function canAddFieldToLevel(string $bundleId, int $level): bool;

  /**
   *
   */
  public function getLevelItemCount(string $bundle, int $level): int;

}
