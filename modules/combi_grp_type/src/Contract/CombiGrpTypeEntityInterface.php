<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Contract;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 *
 */
interface CombiGrpTypeEntityInterface extends CombiGrpItemInterface, EntityChangedInterface, EntityOwnerInterface, EntityPublishedInterface {

  /**
   *
   */
  public function setLevel(int $level): static;

  /**
   *
   */
  public function setWeight(int $weight): static;

  /**
   *
   */
  public function setParentItem(?CombiGrpItemInterface $parent): static;

  /**
   *
   */
  public function getSubgroup(): string;

  /**
   *
   */
  public function setSubgroup(string $subgroup): static;

}
