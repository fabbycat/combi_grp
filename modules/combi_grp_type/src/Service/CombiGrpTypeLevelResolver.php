<?php

declare(strict_types=1);

declare(strict_types=1);

namespace Drupal\combi_grp_type\Service;

use Drupal\combi_grp_type\CombiGrpTypeEvents;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\combi_grp_type\Event\CombiGrpTypeLevelFieldsAlterEvent;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\field\FieldConfigInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 *
 */
final readonly class CombiGrpTypeLevelResolver implements CombiGrpTypeLevelResolverInterface {

  public function __construct(
    private EntityFieldManagerInterface $entityFieldManager,
    private EntityTypeManagerInterface $entityTypeManager,
    private EventDispatcherInterface $eventDispatcher,
  ) {}

  /**
   *
   */
  public function getFieldNamesForLevel(string $bundle, int $level): array {
    $definitions = $this->entityFieldManager->getFieldDefinitions('combi_grp', $bundle);
    $activeFields = [];

    foreach ($definitions as $fieldName => $definition) {
      if (!$definition instanceof FieldConfigInterface) {
        continue;
      }
      if ($this->isFieldActiveAtLevel($definition, $level)) {
        $activeFields[] = $fieldName;
      }
    }

    $event = new CombiGrpTypeLevelFieldsAlterEvent($bundle, $level, $activeFields);
    $this->eventDispatcher->dispatch($event, CombiGrpTypeEvents::LEVEL_FIELDS_ALTER);

    return array_values(array_unique($event->fieldNames));
  }

  /**
   *
   */
  public function assignFieldToSubgroup(string $bundleId, string $fieldName, string $subgroupMachineName): void {
    $fieldConfig = $this->entityTypeManager
      ->getStorage('field_config')
      ->load('combi_grp.' . $bundleId . '.' . $fieldName);

    if (!$fieldConfig instanceof \Drupal\Core\Field\FieldConfigInterface) {
      return;
    }

    $targetSubgroup = $subgroupMachineName !== '' ? $subgroupMachineName : 'root';
    $fieldConfig->setThirdPartySetting('combi_grp_type', 'subgroups', [$targetSubgroup]);
    $fieldConfig->save();
  }

  /**
   *
   */
  public function getFieldNamesForSubgroup(string $bundle, string $subgroupMachineName): array {
    $definitions = $this->entityFieldManager->getFieldDefinitions('combi_grp', $bundle);
    $activeFields = [];

    foreach ($definitions as $fieldName => $definition) {
      if (!$definition instanceof FieldConfigInterface) {
        continue;
      }
      if ($this->isFieldActiveInSubgroup($definition, $subgroupMachineName)) {
        $activeFields[] = $fieldName;
      }
    }

    return $activeFields;
  }

  /**
   *
   */
  public function getLevelsForField(FieldConfigInterface $fieldConfig): array {
    $levels = $fieldConfig->getThirdPartySetting('combi_grp_type', 'levels', [0]);
    return array_values(array_unique(array_map('intval', (array) $levels)));
  }

  /**
   *
   */
  public function getSubgroupsForField(FieldConfigInterface $fieldConfig): array {
    $subgroups = $fieldConfig->getThirdPartySetting('combi_grp_type', 'subgroups', ['root']);
    return array_values(array_unique(array_map('strval', (array) $subgroups)));
  }

  /**
   *
   */
  public function assignFieldToLevels(FieldConfigInterface $fieldConfig, array $levels): void {
    $normalized = array_values(array_unique(array_map('intval', $levels)));
    sort($normalized);
    $fieldConfig->setThirdPartySetting('combi_grp_type', 'levels', $normalized);
    $fieldConfig->save();
  }

  /**
   *
   */
  public function assignFieldToSubgroups(FieldConfigInterface $fieldConfig, array $subgroups): void {
    $normalized = array_values(array_unique(array_map('strval', $subgroups)));
    $derivedLevels = [];

    $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($fieldConfig->getTargetBundle());
    $levelDefs = $bundle instanceof CombiGrpTypeInterface ? $bundle->getLevels() : [];

    foreach ($normalized as $machineName) {
      if ($machineName === 'root') {
        $derivedLevels[] = 0;
      }
      elseif (isset($levelDefs[$machineName])) {
        $derivedLevels[] = $levelDefs[$machineName]->level;
      }
    }

    if ($derivedLevels === []) {
      $derivedLevels = [0];
    }

    sort($derivedLevels);
    $fieldConfig->setThirdPartySetting('combi_grp_type', 'subgroups', $normalized);
    $fieldConfig->setThirdPartySetting('combi_grp_type', 'levels', array_values(array_unique($derivedLevels)));
    $fieldConfig->save();
  }

  /**
   *
   */
  public function isFieldActiveAtLevel(FieldConfigInterface $fieldConfig, int $level): bool {
    return in_array($level, $this->getLevelsForField($fieldConfig), TRUE);
  }

  /**
   *
   */
  public function isFieldActiveInSubgroup(FieldConfigInterface $fieldConfig, string $subgroupMachineName): bool {
    return in_array($subgroupMachineName, $this->getSubgroupsForField($fieldConfig), TRUE);
  }

}
