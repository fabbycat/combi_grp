<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpAccessManagerInterface;
use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Access\AccessResultAllowed;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\user\EntityOwnerInterface;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;

/**
 *
 */
final readonly class CombiGrpAccessManager implements CombiGrpAccessManagerInterface {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   *
   */
  public function checkItemAccess(CombiGrpItemInterface $item, string $operation, AccountInterface $account): AccessResultInterface {
    if ($account->hasPermission('bypass combi grp access') || $account->hasPermission('administer combi grp')) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    // 1. Check host entity access inheritance when attached to a saved host (e.g. Node).
    $hostType = $item->getHostType();
    $hostId = $item->getHostId();
    if ($hostType !== '' && $hostId !== '' && $hostId !== '0' && $this->entityTypeManager->hasDefinition($hostType)) {
      $host = $this->entityTypeManager->getStorage($hostType)->load($hostId);
      if ($host !== NULL) {
        $hostOp = in_array($operation, ['update', 'delete'], TRUE) ? 'update' : 'view';
        $result = $host->access($hostOp, $account, TRUE);
        if ($result instanceof RefinableCacheableDependencyInterface) {
          $result->addCacheableDependency($item);
        }
        return $result;
      }
    }

    // 2. Fallback standalone checks (e.g. during initial creation before host ID is assigned).
    if ($operation === 'view') {
      if ($item instanceof EntityPublishedInterface && !$item->isPublished()) {
        return AccessResult::neutral()->addCacheableDependency($item);
      }
      return AccessResult::allowedIfHasPermission($account, 'view published combi grp items')
        ->addCacheableDependency($item);
    }

    $bundle = $item->bundle();
    $isOwner = $item instanceof EntityOwnerInterface && (int) $item->getOwnerId() === (int) $account->id();

    if ($operation === 'update') {
      if ($account->hasPermission("edit any $bundle combi grp")) {
        return AccessResult::allowed()->cachePerPermissions();
      }
      if ($isOwner && $account->hasPermission("edit own $bundle combi grp")) {
        return AccessResult::allowed()->cachePerPermissions()->cachePerUser()->addCacheableDependency($item);
      }
    }

    if ($operation === 'delete') {
      if ($account->hasPermission("delete any $bundle combi grp")) {
        return AccessResult::allowed()->cachePerPermissions();
      }
      if ($isOwner && $account->hasPermission("delete own $bundle combi grp")) {
        return AccessResult::allowed()->cachePerPermissions()->cachePerUser()->addCacheableDependency($item);
      }
    }

    return AccessResult::neutral()->cachePerPermissions();
  }

  /**
   *
   */
  public function checkCreateAccess(AccountInterface $account, ?string $bundleId = NULL): AccessResultInterface {
    if ($account->hasPermission('bypass combi grp access') || $account->hasPermission('administer combi grp')) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    if ($bundleId !== NULL && $account->hasPermission("create $bundleId combi grp")) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    // Allow authenticated authors creating items inline on host entity forms.
    return AccessResult::allowedIf($account->isAuthenticated())->cachePerUser();
  }

  /**
   *
   */
  public function checkBundlePermissionAccess(
    CombiGrpItemInterface $item,
    string $operation,
    AccountInterface $account,
    ?CacheableDependencyInterface $bundleDependency = NULL,
  ): ?AccessResultInterface {
    $bundleId = $item->bundle();
    $result = match ($operation) {
      'view' => $this->resolveBundleViewAccess($item, $bundleId, $account),
      'update' => $this->resolveBundleOperationAccess($item, $bundleId, 'edit', $account),
      'delete' => $this->resolveBundleOperationAccess($item, $bundleId, 'delete', $account),
      default => NULL,
    };

    if ($result !== NULL && $bundleDependency !== NULL) {
      $result->addCacheableDependency($bundleDependency);
    }

    return $result;
  }

  /**
   *
   */
  private function resolveBundleViewAccess(CombiGrpItemInterface $item, string $bundleId, AccountInterface $account): ?AccessResult {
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

  /**
   *
   */
  private function resolveBundleOperationAccess(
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
