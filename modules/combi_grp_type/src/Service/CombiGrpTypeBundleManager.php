<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Service;

use Drupal\combi_grp\ValueObject\CombiGrpFieldAttachmentOptions;
use Drupal\combi_grp_type\Contract\CombiGrpTypeBundleManagerInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldConfigInterface;
use Drupal\field\FieldStorageConfigInterface;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
final readonly class CombiGrpTypeBundleManager implements CombiGrpTypeBundleManagerInterface {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   *
   */
  public function ensureBundle(
    string $bundleId,
    string $label,
    array $levels = [],
    string $description = '',
  ): CombiGrpTypeInterface {
    $storage = $this->entityTypeManager->getStorage('combi_grp_type');
    $existing = $storage->load($bundleId);
    if ($existing instanceof CombiGrpTypeInterface) {
      return $existing;
    }

    $normalizedLevels = [
      new CombiGrpTypeLevelDefinition(0, $label, 'root'),
    ];
    foreach ($levels as $level) {
      if ($level instanceof CombiGrpTypeLevelDefinition) {
        $normalizedLevels[] = $level;
        continue;
      }

      $raw = (array) $level;
      $normalizedLevels[] = new CombiGrpTypeLevelDefinition(
      level: (int) ($raw['level'] ?? 0),
      label: (string) ($raw['label'] ?? ''),
      machineName: (string) ($raw['machine_name'] ?? ''),
      parentLevel: (int) ($raw['parent_level'] ?? 0),
      parentMachineName: (string) ($raw['parent_machine_name'] ?? ''),
      cardinality: (int) ($raw['cardinality'] ?? -1),
      );
    }

    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeInterface $bundle */
    $bundle = $storage->create([
      'id' => $bundleId,
      'label' => $label,
      'description' => $description,
      'levels' => array_map(static fn(CombiGrpTypeLevelDefinition $def): array => $def->toArray(), $normalizedLevels),
    ]);
    $bundle->save();

    return $bundle;
  }

  /**
   *
   */
  public function attachFieldToBundle(
    string $bundleId,
    string $fieldName,
    string $fieldType,
    ?CombiGrpFieldAttachmentOptions $options = NULL,
  ): FieldConfigInterface {
    $options ??= new CombiGrpFieldAttachmentOptions();
    $label = $options->label !== '' ? $options->label : $fieldName;

    $this->ensureFieldStorage($fieldName, $fieldType, $options->cardinality, $options->storageSettings);

    $storage = $this->entityTypeManager->getStorage('field_config');
    $existing = $storage->load('combi_grp.' . $bundleId . '.' . $fieldName);
    if ($existing instanceof FieldConfigInterface) {
      return $existing;
    }

    /** @var \Drupal\Core\Field\FieldConfigInterface $fieldConfig */
    $fieldConfig = $storage->create([
      'field_name' => $fieldName,
      'entity_type' => 'combi_grp',
      'bundle' => $bundleId,
      'label' => $label,
      'required' => $options->isRequired(),
      'settings' => $options->fieldSettings,
      'third_party_settings' => [
        'combi_grp_type' => [
          'subgroups' => $options->subgroups !== [] ? $options->subgroups : ['root'],
        ],
      ],
    ]);
    $fieldConfig->save();

    return $fieldConfig;
  }

  /**
   *
   */
  private function ensureFieldStorage(
    string $fieldName,
    string $fieldType,
    int $cardinality,
    array $storageSettings,
  ): void {
    $storage = $this->entityTypeManager->getStorage('field_storage_config');
    if ($storage->load('combi_grp.' . $fieldName) instanceof FieldStorageConfigInterface) {
      return;
    }

    $storage->create([
      'field_name' => $fieldName,
      'entity_type' => 'combi_grp',
      'type' => $fieldType,
      'cardinality' => $cardinality,
      'settings' => $storageSettings,
    ])->save();
  }

}
