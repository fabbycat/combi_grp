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
  public function getLevelItemCount(string $bundle, int $level): int;

  /**
   *
   */
  public function canAddFieldToLevel(string $bundle, int $level): bool;

  /**
   *
   */
  public function canAddSubgroupToLevel(string $bundle, int $parentLevel): bool;

}
