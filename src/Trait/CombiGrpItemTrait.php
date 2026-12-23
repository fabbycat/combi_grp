<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Trait;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeManagerInterface;
use Drupal\combi_grp\ValueObject\CombiGrpTreeCoordinate;

/**
 * Provides default tree-traversal implementations for CombiGrpItemInterface.
 *
 * @phpstan-require-implements \Drupal\combi_grp\Contract\CombiGrpItemInterface
 * @mixin \Drupal\combi_grp\Contract\CombiGrpItemInterface
 */
trait CombiGrpItemTrait {

  /**
   *
   */
  protected function treeManager(): CombiGrpTreeManagerInterface {
    return \Drupal::service(CombiGrpTreeManagerInterface::class);
  }

  /**
   *
   */
  public function getTreeRevisionId(): int {
    return (int) ($this->getRevisionId() ?? $this->id());
  }

  /**
   *
   */
  public function getTreeCoordinate(): CombiGrpTreeCoordinate {
    return new CombiGrpTreeCoordinate(
      entityTypeId: $this->getEntityTypeId(),
      entityId: (int) $this->id(),
      revisionId: $this->getTreeRevisionId(),
      parentRevisionId: $this->getParentRevisionId(),
      level: $this->getLevel(),
      weight: $this->getWeight(),
      hostType: $this->getHostType(),
      hostId: $this->getHostId(),
      hostFieldName: $this->getHostFieldName(),
    );
  }

  /**
   *
   */
  public function getParentItem(): ?CombiGrpItemInterface {
    return $this->treeManager()->getParent($this);
  }

  /**
   *
   */
  public function getAncestors(): array {
    return $this->treeManager()->getAncestors($this);
  }

  /**
   *
   */
  public function getChildren(): array {
    return $this->treeManager()->getChildren($this);
  }

  /**
   *
   */
  public function getSiblings(bool $includeSelf = FALSE): array {
    return $this->treeManager()->getSiblings($this, $includeSelf);
  }

  /**
   *
   */
  public function getDescendants(?int $maxDepth = NULL): array {
    return $this->treeManager()->getDescendants($this, $maxDepth);
  }

  /**
   *
   */
  public function hasDescendants(): bool {
    return $this->treeManager()->hasDescendants($this);
  }

}
