<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

/**
 *
 */
interface CombiGrpTreeBuilderInterface {

  /**
   * Orders subgroup definitions depth-first beneath their parent subgroups.
   *
   * @param array<string, \Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition> $definitions
   *
   * @return \Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition[]
   */
  public function flattenDefinitionsDepthFirst(array $definitions, string $parentMachineName = ''): array;

  /**
   * Returns direct child subgroup definitions for a given parent subgroup.
   *
   * @param array<string, \Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition> $definitions
   *
   * @return \Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition[]
   */
  public function getDirectChildDefinitions(array $definitions, string $parentMachineName): array;

  /**
   * Groups runtime child entities by their subgroup machine name.
   *
   * @param \Drupal\combi_grp\Contract\CombiGrpItemInterface $parent
   *
   * @return array<string, \Drupal\combi_grp\Contract\CombiGrpItemInterface[]>
   */
  public function groupChildrenBySubgroup(CombiGrpItemInterface $parent): array;

  /**
   * Returns all descendant subgroup definitions beneath a parent subgroup.
   *
   * @param array<string, \Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition> $definitions
   *
   * @return \Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition[]
   */
  public function getDescendantDefinitions(array $definitions, string $parentMachineName): array;

  /**
   * Groups all runtime descendant entities beneath $ancestor by subgroup machine name.
   *
   * @return array<string, \Drupal\combi_grp\Contract\CombiGrpItemInterface[]>
   */
  public function groupDescendantsBySubgroup(CombiGrpItemInterface $ancestor, ?int $maxDepth = NULL): array;

}
