<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Service;

use Drupal\combi_grp_type\Contract\CombiGrpTypeBundleManagerInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field\FieldConfigInterface;

/**
 *
 */
final readonly class CombiGrpTypeBundleManager implements CombiGrpTypeBundleManagerInterface {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CombiGrpTypeLevelResolverInterface $levelResolver,
  ) {}

  /**
   *
   */
  public function createBundle(string $id, string $label, array $levels = [], string $description = ''): CombiGrpTypeInterface {
    $storage = $this->entityTypeManager->getStorage('combi_grp_type');

    if ($levels === []) {
      $levels = [new CombiGrpTypeLevelDefinition(level: 1, label: 'Level 1')];
    }

    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeInterface $bundle */
    $bundle = $storage->create([
      'id' => $id,
      'label' => $label,
      'description' => $description,
    ]);
    $bundle->setLevels($levels);
    $bundle->save();

    return $bundle;
  }

  /**
   *
   */
  public function attachFieldToBundle(
    string $bundle,
    string $fieldName,
    string $fieldType,
    string $label,
    array $levels,
    array $storageSettings = [],
    array $fieldSettings = [],
    int $cardinality = 1,
    bool $required = FALSE,
  ): FieldConfigInterface {
    $fieldStorage = FieldStorageConfig::loadByName('combi_grp', $fieldName);
    if ($fieldStorage === NULL) {
      $fieldStorage = FieldStorageConfig::create([
        'field_name' => $fieldName,
        'entity_type' => 'combi_grp',
        'type' => $fieldType,
        'cardinality' => $cardinality,
        'settings' => $storageSettings,
      ]);
      $fieldStorage->save();
    }

    $fieldConfig = FieldConfig::loadByName('combi_grp', $bundle, $fieldName);
    if ($fieldConfig === NULL) {
      $fieldConfig = FieldConfig::create([
        'field_storage' => $fieldStorage,
        'bundle' => $bundle,
        'label' => $label,
        'required' => $required,
        'settings' => $fieldSettings,
      ]);
    }
    else {
      $fieldConfig->setLabel($label);
      $fieldConfig->setRequired($required);
      $fieldConfig->setSettings($fieldSettings);
    }

    $this->levelResolver->assignFieldToLevels($fieldConfig, $levels);

    return $fieldConfig;
  }

}
