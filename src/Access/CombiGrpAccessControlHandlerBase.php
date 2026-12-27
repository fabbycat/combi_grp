<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Access;

use Drupal\combi_grp\Contract\CombiGrpAccessManagerInterface;
use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityHandlerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
class CombiGrpAccessControlHandlerBase extends EntityAccessControlHandler implements EntityHandlerInterface {

  public function __construct(
    EntityTypeInterface $entity_type,
    protected readonly CombiGrpAccessManagerInterface $accessManager,
  ) {
    parent::__construct($entity_type);
  }

  /**
   *
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get(CombiGrpAccessManagerInterface::class),
    );
  }

  /**
   *
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    if ($entity instanceof CombiGrpItemInterface) {
      return $this->accessManager->checkItemAccess($entity, $operation, $account);
    }
    return parent::checkAccess($entity, $operation, $account);
  }

  /**
   *
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    assert(is_array($context));
    return $this->accessManager->checkCreateAccess($account, is_string($entity_bundle) ? $entity_bundle : NULL);
  }

}
