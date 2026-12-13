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
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]
   */
  public function getDescendants(CombiGrpItemInterface $item, ?int $maxDepth = NULL): array;

}
