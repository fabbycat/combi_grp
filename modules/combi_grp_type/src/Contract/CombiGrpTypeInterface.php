<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Contract;

use Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition;
use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 *
 */
interface CombiGrpTypeInterface extends ConfigEntityInterface {

  /**
   *
   */
  public function getDescription(): string;

  /**
   *
   */
  public function setDescription(string $description): static;

  /**
   * Returns all hierarchy level definitions keyed by machine name.
   *
   * @return array<string, \Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition>
   */
  public function getLevels(): array;

  /**
   *
   */
  public function getLevelDefinition(int $level): ?CombiGrpTypeLevelDefinition;

  /**
   * @param \Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition[] $levels
   */
  public function setLevels(array $levels): static;

  /**
   *
   */
  public function getMaxLevel(): int;

  /**
   *
   */
  public function getIconMediaId(): ?int;

  /**
   *
   */
  public function setIconMediaId(?int $mediaId): static;

}
