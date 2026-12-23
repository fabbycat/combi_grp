<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

/**
 *
 */
interface CombiGrpTreeManagerInterface {

  /**
   *
   */
  public function syncItem(CombiGrpItemInterface $item): void;

  /**
   *
   */
  public function removeItem(CombiGrpItemInterface $item): void;

  /**
   *
   */
  public function removeHostTree(string $hostType, string $hostId): void;

  /**
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]
   */
  public function getAncestors(CombiGrpItemInterface $item): array;

  /**
   *
   */
  public function getParent(CombiGrpItemInterface $item): ?CombiGrpItemInterface;

  /**
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]
   */
  public function getChildren(CombiGrpItemInterface $item): array;

  /**
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]
   */
  public function getSiblings(CombiGrpItemInterface $item, bool $includeSelf = FALSE): array;

  /**
   * Returns all descendant items below $item ordered by depth and weight.
   *
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]
   */
  public function getDescendants(CombiGrpItemInterface $item, ?int $maxDepth = NULL): array;

  /**
   * Returns descendant revision IDs below $item from the closure table.
   *
   * @return int[]
   */
  public function getDescendantRevisionIds(CombiGrpItemInterface $item, ?int $maxDepth = NULL): array;

  /**
   * Checks whether $item has any descendant items.
   */
  public function hasDescendants(CombiGrpItemInterface $item): bool;

}
