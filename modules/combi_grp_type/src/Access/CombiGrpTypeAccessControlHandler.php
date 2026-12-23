<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Access;

use Drupal\combi_grp\Access\CombiGrpAccessControlHandlerBase;
use Drupal\combi_grp\Contract\CombiGrpAccessManagerInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\user\EntityOwnerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class CombiGrpTypeAccessControlHandler extends CombiGrpAccessControlHandlerBase {

  public function __construct(
    EntityTypeInterface $entity_type,
    CombiGrpAccessManagerInterface $accessManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($entity_type, $accessManager);
  }

  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get(CombiGrpAccessManagerInterface::class),
      $container->get(EntityTypeManagerInterface::class),
    );
  }

  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    if ($account->hasPermission('administer combi grp types')) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    if ($entity instanceof CombiGrpTypeEntityInterface) {
      $bundleId = $entity->bundle();
      $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($bundleId);

      // Deny access if the backing CombiGrpType bundle config no longer exists.
      if (!$bundle instanceof CombiGrpTypeInterface) {
        return AccessResult::forbidden('The backing combi_grp_type bundle does not exist.')
          ->addCacheableDependency($entity);
      }

      // Bundle-specific view override: allow users with explicit per-bundle view permission
      // to view published items even when detached from a host entity.
      if ($operation === 'view' && $account->hasPermission("view $bundleId combi grp")) {
        if (!$entity instanceof EntityPublishedInterface || $entity->isPublished()) {
          return AccessResult::allowed()
            ->cachePerPermissions()
            ->addCacheableDependency($entity)
            ->addCacheableDependency($bundle);
        }
      }

      // Bundle-specific update/delete overrides when explicitly granted on the bundle.
      $isOwner = $entity instanceof EntityOwnerInterface && (int) $entity->getOwnerId() === (int) $account->id();

      if ($operation === 'update') {
        if ($account->hasPermission("edit any $bundleId combi grp")) {
          return AccessResult::allowed()->cachePerPermissions()->addCacheableDependency($bundle);
        }
        if ($isOwner && $account->hasPermission("edit own $bundleId combi grp")) {
          return AccessResult::allowed()->cachePerPermissions()->cachePerUser()->addCacheableDependency($entity);
        }
      }

      if ($operation === 'delete') {
        if ($account->hasPermission("delete any $bundleId combi grp")) {
          return AccessResult::allowed()->cachePerPermissions()->addCacheableDependency($bundle);
        }
        if ($isOwner && $account->hasPermission("delete own $bundleId combi grp")) {
          return AccessResult::allowed()->cachePerPermissions()->cachePerUser()->addCacheableDependency($entity);
        }
      }
    }

    // Fall back to base host-entity inheritance and global permissions in combi_grp.
    return parent::checkAccess($entity, $operation, $account);
  }

  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    if ($account->hasPermission('administer combi grp types')) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    if (is_string($entity_bundle) && $entity_bundle !== '') {
      $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($entity_bundle);
      if (!$bundle instanceof CombiGrpTypeInterface) {
        return AccessResult::forbidden('Cannot create items for a non-existent combi_grp_type bundle.');
      }

      if ($account->hasPermission("create $entity_bundle combi grp")) {
        return AccessResult::allowed()
          ->cachePerPermissions()
          ->addCacheableDependency($bundle);
      }
    }

    return parent::checkCreateAccess($account, $context, $entity_bundle);
  }

}
