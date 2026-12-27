<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Access;

use Drupal\combi_grp\Access\CombiGrpAccessControlHandlerBase;
use Drupal\combi_grp\Contract\CombiGrpAccessManagerInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\Core\Access\AccessResultAllowed;
use Drupal\Core\Access\AccessResultForbidden;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
final class CombiGrpTypeAccessControlHandler extends CombiGrpAccessControlHandlerBase {

  protected EntityTypeManagerInterface $entityTypeManager;

  public function __construct(
    EntityTypeInterface $entity_type,
    CombiGrpAccessManagerInterface $accessManager,
    EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($entity_type, $accessManager);
    $this->entityTypeManager = $entityTypeManager;
  }

  /**
   *
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get(CombiGrpAccessManagerInterface::class),
      $container->get(EntityTypeManagerInterface::class),
    );
  }

  /**
   *
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    if ($account->hasPermission('administer combi grp types')) {
      return (new AccessResultAllowed())->cachePerPermissions();
    }

    if ($entity instanceof CombiGrpTypeEntityInterface) {
      $bundle = $this->loadBundle($entity->bundle());
      if ($bundle === NULL) {
        return (new AccessResultForbidden('The backing combi_grp_type bundle does not exist.'))
          ->addCacheableDependency($entity);
      }

      $bundleAccess = $this->accessManager->checkBundlePermissionAccess($entity, (string) $operation, $account, $bundle);
      if ($bundleAccess !== NULL) {
        return $bundleAccess;
      }
    }

    return parent::checkAccess($entity, $operation, $account);
  }

  /**
   *
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    if ($account->hasPermission('administer combi grp types')) {
      return (new AccessResultAllowed())->cachePerPermissions();
    }

    if (is_string($entity_bundle) && $entity_bundle !== '') {
      $bundle = $this->loadBundle($entity_bundle);
      if ($bundle === NULL) {
        return new AccessResultForbidden('Cannot create items for a non-existent combi_grp_type bundle.');
      }

      if ($account->hasPermission("create $entity_bundle combi grp")) {
        return (new AccessResultAllowed())
          ->cachePerPermissions()
          ->addCacheableDependency($bundle);
      }
    }

    return parent::checkCreateAccess($account, $context, $entity_bundle);
  }

  /**
   *
   */
  private function loadBundle(string $bundleId): ?CombiGrpTypeInterface {
    $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($bundleId);
    return $bundle instanceof CombiGrpTypeInterface ? $bundle : NULL;
  }

}
