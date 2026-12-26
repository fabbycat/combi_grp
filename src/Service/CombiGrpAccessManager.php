<?php

declare(strict_types=1);

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpAccessManagerInterface;
use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\Core\Access\AccessResultAllowed;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Access\AccessResultNeutral;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
final readonly class CombiGrpAccessManager implements CombiGrpAccessManagerInterface {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CombiGrpBundlePermissionEvaluator $bundlePermissionEvaluator,
  ) {}

  /**
   *
   */
  public function checkItemAccess(CombiGrpItemInterface $item, string $operation, AccountInterface $account): AccessResultInterface {
    if ($this->hasGlobalAdminAccess($account)) {
      return (new AccessResultAllowed())->cachePerPermissions();
    }

    $hostAccess = $this->checkHostInheritedAccess($item, $operation, $account);
    if ($hostAccess !== NULL) {
      return $hostAccess;
    }

    return $this->checkStandaloneItemAccess($item, $operation, $account);
  }

  /**
   *
   */
  public function checkCreateAccess(AccountInterface $account, ?string $bundle = NULL): AccessResultInterface {
    assert($bundle === NULL || is_string($bundle));
    if ($this->hasGlobalAdminAccess($account) || $account->hasPermission('create combi grp items')) {
      return (new AccessResultAllowed())->cachePerPermissions();
    }

    return (new AccessResultNeutral())->cachePerPermissions();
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
    return $this->bundlePermissionEvaluator->evaluate($item, $operation, $account, $bundleDependency);
  }

  /**
   *
   */
  private function hasGlobalAdminAccess(AccountInterface $account): bool {
    return $account->hasPermission('bypass combi grp access') || $account->hasPermission('administer combi grp');
  }

  /**
   *
   */
  private function checkHostInheritedAccess(CombiGrpItemInterface $item, string $operation, AccountInterface $account): ?AccessResultInterface {
    $hostType = $item->getHostType();
    $hostId = $item->getHostId();
    if ($hostType === '' || $hostId === '' || $hostId === '0' || !$this->entityTypeManager->hasDefinition($hostType)) {
      return NULL;
    }

    $host = $this->entityTypeManager->getStorage($hostType)->load($hostId);
    if ($host === NULL) {
      return NULL;
    }

    $hostOp = in_array($operation, ['update', 'delete'], TRUE) ? 'update' : 'view';
    $result = $host->access($hostOp, $account, TRUE);
    if ($result instanceof RefinableCacheableDependencyInterface) {
      $result->addCacheableDependency($item);
    }

    return $result;
  }

  /**
   *
   */
  private function checkStandaloneItemAccess(CombiGrpItemInterface $item, string $operation, AccountInterface $account): AccessResultInterface {
    if ($operation === 'view' && $account->hasPermission('view combi grp items')) {
      $isPublished = !$item instanceof EntityPublishedInterface || $item->isPublished();
      if ($isPublished) {
        return (new AccessResultAllowed())->cachePerPermissions()->addCacheableDependency($item);
      }
    }

    if (in_array($operation, ['update', 'delete'], TRUE) && $account->hasPermission('edit any combi grp items')) {
      return (new AccessResultAllowed())->cachePerPermissions();
    }

    return (new AccessResultNeutral())->cachePerPermissions();
  }

}
