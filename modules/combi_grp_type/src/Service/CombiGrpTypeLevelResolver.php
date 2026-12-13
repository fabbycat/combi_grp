<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Service;

use Drupal\combi_grp_type\CombiGrpTypeEvents;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\combi_grp_type\Event\CombiGrpTypeLevelFieldsAlterEvent;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\field\FieldConfigInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 *
 */
final readonly class CombiGrpTypeLevelResolver implements CombiGrpTypeLevelResolverInterface {

  public function __construct(
    private EntityFieldManagerInterface $entityFieldManager,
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
  public function getLevelsForField(FieldConfigInterface $fieldConfig): array {
    $levels = $fieldConfig->getThirdPartySetting('combi_grp_type', 'levels', [1]);
    return array_values(array_unique(array_map('intval', (array) $levels)));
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
  public function isFieldActiveAtLevel(FieldConfigInterface $fieldConfig, int $level): bool {
    return in_array($level, $this->getLevelsForField($fieldConfig), TRUE);
  }

}
