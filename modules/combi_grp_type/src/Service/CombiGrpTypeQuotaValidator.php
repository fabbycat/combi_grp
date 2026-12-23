<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Service;

use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeBuilderInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeQuotaValidatorInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 *
 */
final readonly class CombiGrpTypeQuotaValidator implements CombiGrpTypeQuotaValidatorInterface {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CombiGrpTypeLevelResolverInterface $levelResolver,
    private CombiGrpTreeBuilderInterface $treeBuilder,
    private CombiGrpSettingsInterface $settings,
  ) {}

  /**
   *
   */
  public function canAddSubgroup(string $bundleId, string $parentSubgroup = 'root'): bool {
    $maxNested = $this->settings->getMaxNestedGroups();
    if ($maxNested <= 0 || !$this->settings->isStrictQuotaEnforcement()) {
      return TRUE;
    }

    $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($bundleId);
    if (!$bundle instanceof CombiGrpTypeInterface) {
      return TRUE;
    }

    $levels = $bundle->getLevels();
    $parentDepth = ($parentSubgroup !== '' && $parentSubgroup !== 'root' && isset($levels[$parentSubgroup]))
      ? $levels[$parentSubgroup]->level
      : 0;

    if (($parentDepth + 1) > $maxNested) {
      return FALSE;
    }

    $allDescendants = $this->treeBuilder->getDescendantDefinitions($levels, 'root');
    return count($allDescendants) < $maxNested;
  }

  /**
   *
   */
  public function canAddSubgroupToLevel(string $bundle, int $parentLevel): bool {
    $maxNested = $this->settings->getMaxNestedGroups();
    if ($maxNested <= 0 || !$this->settings->isStrictQuotaEnforcement()) {
      return TRUE;
    }

    if (($parentLevel + 1) > $maxNested) {
      return FALSE;
    }

    $bundleEntity = $this->entityTypeManager->getStorage('combi_grp_type')->load($bundle);
    if ($bundleEntity instanceof CombiGrpTypeInterface) {
      $allDescendants = $this->treeBuilder->getDescendantDefinitions($bundleEntity->getLevels(), 'root');
      if (count($allDescendants) >= $maxNested) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   *
   */
  public function canAddFieldToLevel(string $bundleId, int $level): bool {
    $maxFields = $this->settings->getMaxFieldsPerGroup();
    if ($maxFields <= 0 || !$this->settings->isStrictQuotaEnforcement()) {
      return TRUE;
    }

    return $this->getLevelItemCount($bundleId, $level) < $maxFields;
  }

  /**
   *
   */
  public function getLevelItemCount(string $bundle, int $level): int {
    return count($this->levelResolver->getFieldNamesForLevel($bundle, $level));
  }

}
