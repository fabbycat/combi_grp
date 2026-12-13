<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Service;

use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeQuotaValidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 *
 */
final readonly class CombiGrpTypeQuotaValidator implements CombiGrpTypeQuotaValidatorInterface {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CombiGrpTypeLevelResolverInterface $levelResolver,
    private ConfigFactoryInterface $configFactory,
  ) {}

  /**
   *
   */
  public function getLevelItemCount(string $bundle, int $level): int {
    // 1. Count direct fields assigned to this level.
    $directFieldsCount = count($this->levelResolver->getFieldNamesForLevel($bundle, $level));

    // 2. Count direct child subgroups attached under this parent level (each counts as 1 field).
    $childSubgroupsCount = 0;
    $bundleEntity = $this->entityTypeManager->getStorage('combi_grp_type')->load($bundle);
    if ($bundleEntity instanceof CombiGrpTypeInterface) {
      foreach ($bundleEntity->getLevels() as $levelDef) {
        if ($levelDef->level > 0 && $levelDef->parentLevel === $level) {
          $childSubgroupsCount++;
        }
      }
    }

    return $directFieldsCount + $childSubgroupsCount;
  }

  /**
   *
   */
  public function canAddFieldToLevel(string $bundle, int $level): bool {
    $maxFields = (int) ($this->configFactory->get('combi_grp.settings')->get('max_fields_per_group') ?? 0);
    if ($maxFields === 0) {
      return TRUE;
    }

    return $this->getLevelItemCount($bundle, $level) < $maxFields;
  }

  /**
   *
   */
  public function canAddSubgroupToLevel(string $bundle, int $parentLevel): bool {
    $config = $this->configFactory->get('combi_grp.settings');
    $maxNested = (int) ($config->get('max_nested_groups') ?? 0);
    $targetLevel = $parentLevel + 1;

    // Level 0 is the root wrapper; nested subgroups start at Level 1.
    if ($maxNested > 0 && $targetLevel > $maxNested) {
      return FALSE;
    }

    // Adding a subgroup under $parentLevel consumes 1 field slot on $parentLevel.
    return $this->canAddFieldToLevel($bundle, $parentLevel);
  }

}
