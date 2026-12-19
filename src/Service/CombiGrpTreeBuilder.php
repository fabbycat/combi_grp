<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeBuilderInterface;

/**
 *
 */
final readonly class CombiGrpTreeBuilder implements CombiGrpTreeBuilderInterface {

  /**
   *
   */
  public function flattenDefinitionsDepthFirst(array $definitions, string $parentMachineName = ''): array {
    $ordered = [];
    foreach ($definitions as $def) {
      if ($def->level === 0 || $def->machineName === '') {
        continue;
      }
      $currentParent = $def->parentMachineName === 'root' ? '' : $def->parentMachineName;
      if ($currentParent === $parentMachineName) {
        $ordered[] = $def;
        array_push($ordered, ...$this->flattenDefinitionsDepthFirst($definitions, $def->machineName));
      }
    }
    return $ordered;
  }

  /**
   *
   */
  public function getDirectChildDefinitions(array $definitions, string $parentMachineName): array {
    $matches = [];
    foreach ($definitions as $def) {
      if ($def->level === 0 || $def->machineName === '') {
        continue;
      }
      $defParent = $def->parentMachineName !== '' ? $def->parentMachineName : 'root';
      if ($defParent === $parentMachineName) {
        $matches[] = $def;
      }
    }
    return $matches;
  }

  /**
   *
   */
  public function groupChildrenBySubgroup(CombiGrpItemInterface $parent): array {
    $grouped = [];
    foreach ($parent->getChildren() as $child) {
      $grouped[$child->getSubgroup()][] = $child;
    }
    return $grouped;
  }

}
