<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultAllowed;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
final readonly class CombiGrpBundlePermissionEvaluator {

  public function evaluate(
    CombiGrpItemInterface $item,
    string $operation,
    AccountInterface $account,
    ?CacheableDependencyInterface $bundleDependency = NULL,
  ): ?AccessResultInterface {
    $bundleId = $item->bundle();
    $result = match ($operation) {
      'view' => $this->resolveViewAccess($item, $bundleId, $account),
      'update' => $this->resolveOperationAccess($item, $bundleId, 'edit', $account),
      'delete' => $this->resolveOperationAccess($item, $bundleId, 'delete', $account),
      default => NULL,
    };

    if ($result !== NULL && $bundleDependency !== NULL) {
      $result->addCacheableDependency($bundleDependency);
    }

    return $result;
  }

  private function resolveViewAccess(CombiGrpItemInterface $item, string $bundleId, AccountInterface $account): ?AccessResult {
    if (!$account->hasPermission("view $bundleId combi grp")) {
      return NULL;
    }
    if ($item instanceof EntityPublishedInterface && !$item->isPublished()) {
      return NULL;
    }

    return (new AccessResultAllowed())
      ->cachePerPermissions()
      ->addCacheableDependency($item);
  }

  private function resolveOperationAccess(
    CombiGrpItemInterface $item,
    string $bundleId,
    string $verb,
    AccountInterface $account,
  ): ?AccessResult {
    if ($account->hasPermission("$verb any $bundleId combi grp")) {
      return (new AccessResultAllowed())->cachePerPermissions();
    }

    $isOwner = $item instanceof EntityOwnerInterface && (int) $item->getOwnerId() === (int) $account->id();
    if ($isOwner && $account->hasPermission("$verb own $bundleId combi grp")) {
      return (new AccessResultAllowed())
        ->cachePerPermissions()
        ->cachePerUser()
        ->addCacheableDependency($item);
    }

    return NULL;
  }

}
