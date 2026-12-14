<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Hook;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeManagerInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 *
 */
final readonly class CombiGrpEntityLifecycleHooks {

  public function __construct(
    private CombiGrpTreeManagerInterface $treeManager,
  ) {}

  /**
 *
 */
  #[Hook('entity_insert')]
  #[Hook('entity_update')]
  public function onItemSave(EntityInterface $entity): void {
    if ($entity instanceof CombiGrpItemInterface) {
      $this->treeManager->syncItem($entity);
    }
  }

  /**
 *
 */
  #[Hook('entity_delete')]
  public function onItemDelete(EntityInterface $entity): void {
    if ($entity instanceof CombiGrpItemInterface) {
      $this->treeManager->removeItem($entity);
      return;
    }

    if ($entity instanceof ContentEntityInterface && $entity->id() !== NULL) {
      $this->treeManager->removeHostTree($entity->getEntityTypeId(), (string) $entity->id());
    }
  }

}
