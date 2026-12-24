<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Cache\CacheableDependencyInterface;

/**
 *
 */
interface CombiGrpAccessManagerInterface {

  /**
   *
   */
  public function checkItemAccess(CombiGrpItemInterface $item, string $operation, AccountInterface $account): AccessResultInterface;

  /**
   *
   */
  public function checkCreateAccess(AccountInterface $account, ?string $bundleId = NULL): AccessResultInterface;

  /**
   * Evaluates explicit per-bundle permissions for a CombiGrpItemInterface entity.
   */
  public function checkBundlePermissionAccess(
    CombiGrpItemInterface $item,
    string $operation,
    AccountInterface $account,
    ?CacheableDependencyInterface $bundleDependency = NULL,
  ): ?AccessResultInterface;

}
