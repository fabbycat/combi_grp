<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

use Drupal\combi_grp\ValueObject\CombiGrpTreeCoordinate;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\RevisionableInterface;

/**
 *
 */
interface CombiGrpItemInterface extends ContentEntityInterface, RevisionableInterface {

  /**
   *
   */
  public function getTreeCoordinate(): CombiGrpTreeCoordinate;

  /**
   *
   */
  public function getTreeRevisionId(): int;

  /**
   *
   */
  public function getParentItem(): ?CombiGrpItemInterface;

  /**
   *
   */
  public function getParentRevisionId(): ?int;

  /**
   *
   */
  public function getLevel(): int;

  /**
   *
   */
  public function getWeight(): int;

  /**
   *
   */
  public function getHostType(): string;

  /**
   *
   */
  public function getHostId(): string;

  /**
   *
   */
  public function getHostFieldName(): string;

  /**
   *
   */
  public function getSubgroup(): string;

  /**
   *
   */
  public function setHostContext(string $hostType, string $hostId, string $hostFieldName): static;

  /**
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]
   */
  public function getAncestors(): array;

  /**
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]
   */
  public function getChildren(): array;

  /**
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]
   */
  public function getSiblings(bool $includeSelf = FALSE): array;

  /**
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]
   */
  public function getDescendants(?int $maxDepth = NULL): array;

  /**
   *
   */
  public function hasDescendants(): bool;

}
