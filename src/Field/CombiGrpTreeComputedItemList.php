<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Field;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\Core\Field\EntityReferenceFieldItemList;
use Drupal\Core\TypedData\ComputedItemListTrait;

/**
 *
 */
class CombiGrpTreeComputedItemList extends EntityReferenceFieldItemList {
  use ComputedItemListTrait;

  /**
   *
   */
  protected function computeValue(): void {
    $entity = $this->getEntity();
    if (!$entity instanceof CombiGrpItemInterface) {
      return;
    }

    $relation = $this->getSetting('tree_relation') ?? 'children';
    $items = match ($relation) {
      'ancestors' => $entity->getAncestors(),
      'parent' => ($parent = $entity->getParentItem()) ? [$parent] : [],
      'children' => $entity->getChildren(),
      'siblings' => $entity->getSiblings(FALSE),
      'descendants' => $entity->getDescendants(),
      default => [],
    };

    foreach (array_values($items) as $delta => $item) {
      $this->list[$delta] = $this->createItem($delta, [
        'target_id' => $item->id(),
        'target_revision_id' => $item->getTreeRevisionId(),
      ]);
    }
  }

}
