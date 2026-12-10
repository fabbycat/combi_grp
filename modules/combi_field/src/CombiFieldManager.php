<?php

declare(strict_types=1);

namespace Drupal\combi_field;

use Drupal\Core\Field\FieldException;
use Drupal\combi_field\Plugin\Field\FieldType\CombiFieldItem;
use Drupal\Component\Plugin\Discovery\CachedDiscoveryInterface;
use Drupal\combi_grp\CombiGrpFieldTreeManagerInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\Field\WidgetPluginManager;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 *
 */
final class CombiFieldManager implements CombiFieldManagerInterface {

  use StringTranslationTrait;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected FieldTypePluginManagerInterface $fieldTypeManager,
    protected ConfigFactoryInterface $configFactory,
    protected CombiGrpFieldTreeManagerInterface $treeManager,
    protected ModuleHandlerInterface $moduleHandler,
    protected WidgetPluginManager $widgetManager,
    protected EntityDisplayRepositoryInterface $entityDisplayRepository,
  ) {}

  /**
   *
   */
  public function getAllowedFieldTypes(?string $parentCombiTypeId = NULL): array {
    $config = $this->configFactory->get('combi_field.settings');
    $allowed = $config->get('allowed_field_types') ?? [];
    $maxDepth = (int) ($config->get('max_depth') ?? 3);

    $definitions = $this->fieldTypeManager->getDefinitions();
    $filtered = array_intersect_key($definitions, array_filter($allowed));

    if (!empty($allowed['media']) && $this->moduleHandler->moduleExists('media') && isset($definitions['entity_reference'])) {
      $filtered['media'] = [
        'id' => 'media',
        'label' => $this->t('Media'),
        'description' => $this->t('Reference existing media items or upload new ones via Media Library.'),
        'category' => 'general',
        'weight' => -5,
        'provider' => 'media',
        'default_widget' => $this->widgetManager->hasDefinition('media_library_widget')
          ? 'media_library_widget'
          : 'entity_reference_autocomplete',
        'default_formatter' => 'entity_reference_entity_view',
      ] + $definitions['entity_reference'];
    }

    if ($parentCombiTypeId !== NULL && $maxDepth !== 1) {
      $ancestorDepth = $this->getAncestorDepth($parentCombiTypeId);
      if ($maxDepth === 0 || ($ancestorDepth + 1) < $maxDepth) {
        $filtered['combi_group'] = [
          'id' => 'combi_group',
          'label' => $this->t('Subgroup'),
          'description' => $this->t('A nested group wrapper that holds child subfields.'),
          'category' => 'general',
          'weight' => -10,
        ];
      }
      foreach ($definitions as $pluginId => $definition) {
        $pluginId = (string) $pluginId;
        if (str_starts_with($pluginId, 'combi_field:')) {
          $candidateChildId = substr($pluginId, strlen('combi_field:'));
          if ($this->wouldCreateCycle($parentCombiTypeId, $candidateChildId)) {
            continue;
          }
          if ($maxDepth > 0) {
            $childSubtreeDepth = $this->getSubtreeDepth($candidateChildId);
            if (($ancestorDepth + 1 + $childSubtreeDepth) > $maxDepth) {
              continue;
            }
          }
          $filtered[$pluginId] = $definition;
        }
      }

    }

    return $filtered;
  }

  /**
   * {@inheritdoc}
   */
  public function getExpandedSubfields(string $combiTypeId, array $visited = []): array {
    if (in_array($combiTypeId, $visited, TRUE)) {
      return [];
    }
    $visited[] = $combiTypeId;

    /** @var \Drupal\combi_field\CombiFieldTypeInterface|null $combiType */
    $combiType = $this->entityTypeManager->getStorage('combi_field_type')->load($combiTypeId);
    if (!$combiType) {
      return [];
    }

    $subfields = $combiType->getSubfields();
    foreach ($subfields as &$subfield) {
      if (str_starts_with($subfield['type'], 'combi_field:')) {
        $childId = substr($subfield['type'], strlen('combi_field:'));
        $subfield['nested_subfields'] = $this->getExpandedSubfields($childId, $visited);
      }
    }
    unset($subfield);

    return $subfields;
  }

  /**
   * Resolves direct child composite IDs and virtual inline subgroup IDs.
   *
   * @param string $id
   *   A CombiFieldType ID or a virtual subgroup path (`typeId::group1::group2`).
   *
   * @return string[]
   *   Direct child IDs for depth and cycle traversal.
   */
  protected function resolveChildIds(string $id): array {
    $parts = explode('::', $id);
    $typeId = array_shift($parts);

    /** @var \Drupal\combi_field\CombiFieldTypeInterface|null $entity */
    $entity = $this->entityTypeManager->getStorage('combi_field_type')->load($typeId);
    if (!$entity) {
      return [];
    }

    $subfields = $entity->getSubfields();
    foreach ($parts as $segment) {
      $found = NULL;
      foreach ($subfields as $item) {
        if (($item['name'] ?? '') === $segment && ($item['type'] ?? '') === 'combi_group') {
          $found = $item['subfields'] ?? [];
          break;
        }
      }
      if ($found === NULL) {
        return [];
      }
      $subfields = $found;
    }

    $children = [];
    foreach ($subfields as $subfield) {
      $type = (string) ($subfield['type'] ?? '');
      if ($type === 'combi_group') {
        $children[] = $id . '::' . $subfield['name'];
      }
      elseif (str_starts_with($type, 'combi_field:')) {
        $children[] = substr($type, strlen('combi_field:'));
      }
    }

    return $children;
  }

  /**
   *
   */
  public function getSubtreeDepth(string $combiTypeId): int {
    return $this->treeManager->getSubtreeDepth($combiTypeId, fn(string $id): array => $this->resolveChildIds($id));
  }

  /**
   * {@inheritdoc}
   */
  public function getAncestorDepth(string $targetId): int {
    $all = $this->entityTypeManager->getStorage('combi_field_type')->loadMultiple();
    $maxParent = 0;

    foreach ($all as $candidateParent) {
      /** @var \Drupal\combi_field\CombiFieldTypeInterface $candidateParent */
      foreach ($candidateParent->getSubfields() as $subfield) {
        if ($subfield['type'] === 'combi_field:' . $targetId) {
          $maxParent = max($maxParent, 1 + $this->getAncestorDepth($candidateParent->id()));
        }
      }
    }

    return $maxParent;
  }

  /**
   *
   */
  public function isBundleAllowed(string $entityTypeId, string $bundle): bool {
    $allowed = $this->configFactory->get('combi_field.settings')->get('allowed_entity_bundles') ?? [];
    if (empty($allowed)) {
      return TRUE;
    }
    return isset($allowed[$entityTypeId][$bundle]);
  }

  /**
   *
   */
  public function wouldCreateCycle(string $parentId, string $candidateChildId): bool {
    return $this->treeManager->wouldCreateCycle($parentId, $candidateChildId, fn(string $id): array => $this->resolveChildIds($id));
  }

  /**
   *
   */
  public function createCombiFieldType(string $id, string $label, string $description = ''): CombiFieldTypeInterface {
    $storage = $this->entityTypeManager->getStorage('combi_field_type');
    /** @var \Drupal\combi_field\CombiFieldTypeInterface $entity */
    $entity = $storage->load($id) ?? $storage->create([
      'id' => $id,
      'label' => $label,
      'description' => $description,
    ]);
    $entity->save();
    return $entity;
  }

  /**
   * {@inheritdoc}
   */
  public function addSubfield(string $combiTypeId, string $subfieldName, string $fieldTypeId, array $options = [], string $parentPath = ''): void {
    $allowed = $this->getAllowedFieldTypes($combiTypeId);
    if (!isset($allowed[$fieldTypeId]) && !($fieldTypeId === 'entity_reference' && isset($allowed['media']))) {
      throw new \InvalidArgumentException(sprintf(
        'Field type "%s" is disabled, exceeds max subgroup depth, or creates a circular dependency.',
        $fieldTypeId
      ));
    }

    /** @var \Drupal\combi_field\CombiFieldTypeInterface|null $combiType */
    $combiType = $this->entityTypeManager->getStorage('combi_field_type')->load($combiTypeId);
    if (!$combiType) {
      throw new \InvalidArgumentException(sprintf('CombiFieldType "%s" does not exist.', $combiTypeId));
    }

    $maxDepth = (int) ($this->configFactory->get('combi_field.settings')->get('max_depth') ?? 3);
    $pathSegments = $parentPath === '' ? [] : explode('.', $parentPath);
    $currentDepth = count($pathSegments) + 1 + $this->getAncestorDepth($combiTypeId);

    if ($fieldTypeId === 'combi_group' && $maxDepth > 0 && $currentDepth >= $maxDepth) {
      throw new \InvalidArgumentException(sprintf(
        'Adding subgroup "%s" exceeds max subgroup depth of %d.',
        $subfieldName,
        $maxDepth
      ));
    }

    if ($fieldTypeId === 'combi_group') {
      $subfieldConfig = [
        'name' => $subfieldName,
        'label' => $options['label'] ?? ucfirst(str_replace('_', ' ', $subfieldName)),
        'description' => $options['description'] ?? '',
        'type' => 'combi_group',
        'cardinality' => (int) ($options['cardinality'] ?? 1),
        'weight' => (int) ($options['weight'] ?? 0),
        'display_weight' => (int) ($options['display_weight'] ?? ($options['weight'] ?? 0)),
        'label_display' => $options['label_display'] ?? 'above',
        'required' => (bool) ($options['required'] ?? FALSE),
        'translatable' => (bool) ($options['translatable'] ?? TRUE),
        'subfields' => $options['subfields'] ?? [],
      ];
    }
    else {
      if ($fieldTypeId === 'media') {
        $fieldTypeId = 'entity_reference';
        $options['storage_settings'] = ['target_type' => 'media'] + ($options['storage_settings'] ?? []);
        if (empty($options['widget_type']) && $this->widgetManager->hasDefinition('media_library_widget')) {
          $options['widget_type'] = 'media_library_widget';
        }
        if (empty($options['formatter_type'])) {
          $options['formatter_type'] = 'entity_reference_entity_view';
        }
      }

      $definition = $this->fieldTypeManager->getDefinition($fieldTypeId);
      $subfieldConfig = [
        'name' => $subfieldName,
        'label' => $options['label'] ?? ucfirst(str_replace('_', ' ', $subfieldName)),
        'description' => $options['description'] ?? '',
        'type' => $fieldTypeId,
        'cardinality' => (int) ($options['cardinality'] ?? 1),
        'weight' => (int) ($options['weight'] ?? 0),
        'display_weight' => (int) ($options['display_weight'] ?? ($options['weight'] ?? 0)),
        'label_display' => $options['label_display'] ?? 'above',
        'required' => (bool) ($options['required'] ?? FALSE),
        'translatable' => (bool) ($options['translatable'] ?? TRUE),
        'storage_settings' => $options['storage_settings'] ?? $this->fieldTypeManager->getDefaultStorageSettings($fieldTypeId),
        'field_settings' => $options['field_settings'] ?? $this->fieldTypeManager->getDefaultFieldSettings($fieldTypeId),
        'default_value' => $options['default_value'] ?? [],
        'widget_type' => $options['widget_type'] ?? $definition['default_widget'],
        'widget_settings' => $options['widget_settings'] ?? [],
        'formatter_type' => $options['formatter_type'] ?? $definition['default_formatter'],
        'formatter_settings' => $options['formatter_settings'] ?? [],
      ];
    }

    $subfields = $combiType->getSubfields();
    $this->insertSubfieldAtPath($subfields, $pathSegments, $subfieldConfig);
    $combiType->set('subfields', $subfields)->save();
    if ($this->fieldTypeManager instanceof CachedDiscoveryInterface) {
      $this->fieldTypeManager->clearCachedDefinitions();
    }
    $this->treeManager->syncAttachedFieldStorage('combi_field:' . $combiTypeId);

    $this->treeManager->syncAttachedFieldStorage('combi_field:' . $combiTypeId);
  }

  /**
   * {@inheritdoc}
   */
  public function attachToBundle(string $combiTypeId, string $entityTypeId, string $bundle, string $fieldName, string $label, int $cardinality = -1): void {
    if (!$this->isBundleAllowed($entityTypeId, $bundle)) {
      throw new \InvalidArgumentException(sprintf(
        'Entity type "%s" bundle "%s" is not enabled in Combi Fields settings.',
        $entityTypeId,
        $bundle
      ));
    }

    $derivativeType = 'combi_field:' . $combiTypeId;

    if (!FieldStorageConfig::loadByName($entityTypeId, $fieldName)) {
      $fieldStorage = FieldStorageConfig::create([
        'field_name' => $fieldName,
        'entity_type' => $entityTypeId,
        'type' => $derivativeType,
        'cardinality' => -1,
      ]);

      $schema = CombiFieldItem::schema($fieldStorage);
      foreach (array_keys($schema['columns'] ?? []) as $columnSuffix) {
        $fullColumnName = $fieldName . '_' . $columnSuffix;
        if (strlen($fullColumnName) > 64) {
          throw new FieldException(sprintf(
            'SQL column "%s" (%d characters) exceeds MySQL\'s 64-character identifier limit. Use a shorter field machine name or shorter subfield names.',
            $fullColumnName,
            strlen($fullColumnName)
          ));
        }
      }

      $fieldStorage->save();
    }

    if (!FieldConfig::loadByName($entityTypeId, $bundle, $fieldName)) {
      FieldConfig::create([
        'field_name' => $fieldName,
        'entity_type' => $entityTypeId,
        'bundle' => $bundle,
        'label' => $label,
      ])->save();
    }

    $this->entityDisplayRepository->getFormDisplay($entityTypeId, $bundle)
      ->setComponent($fieldName, [
        'type' => 'combi_field_default',
      ])
      ->save();

    $this->entityDisplayRepository->getViewDisplay($entityTypeId, $bundle)
      ->setComponent($fieldName, [
        'type' => 'combi_field_default',
      ])
      ->save();

  }

  /**
   * Recursively expands inline combi_group wrappers and combi_field references.
   */
  protected function expandSubfieldArray(array $subfields, array $visited): array {
    $expanded = [];
    foreach ($subfields as $key => $subfield) {
      $name = (string) ($subfield['name'] ?? $key);
      $subfield['name'] = $name;
      if (($subfield['type'] ?? '') === 'combi_group') {
        $subfield['nested_subfields'] = $this->expandSubfieldArray($subfield['subfields'] ?? [], $visited);
      }
      elseif (str_starts_with((string) ($subfield['type'] ?? ''), 'combi_field:')) {
        $childTypeId = substr($subfield['type'], strlen('combi_field:'));
        $subfield['nested_subfields'] = $this->getExpandedSubfields($childTypeId, $visited);
      }
      $expanded[$name] = $subfield;
    }
    return $expanded;
  }

  /**
   * Inserts a subfield into the target parent subgroup path (associatively keyed).
   */
  protected function insertSubfieldAtPath(array &$subfields, array $pathSegments, array $newSubfield): void {
    if (empty($pathSegments)) {
      $name = $newSubfield['name'];
      if (isset($subfields[$name])) {
        throw new \InvalidArgumentException(sprintf('Subfield "%s" already exists at this level.', $name));
      }
      if (!isset($newSubfield['weight']) || $newSubfield['weight'] === 0) {
        $newSubfield['weight'] = count($subfields);
        $newSubfield['display_weight'] = $newSubfield['weight'];
      }
      $subfields[$name] = $newSubfield;
      return;
    }

    $head = array_shift($pathSegments);
    if (isset($subfields[$head]) && ($subfields[$head]['type'] ?? '') === 'combi_group') {
      $subfields[$head]['subfields'] ??= [];
      $this->insertSubfieldAtPath($subfields[$head]['subfields'], $pathSegments, $newSubfield);
      return;
    }

    throw new \InvalidArgumentException(sprintf('Parent subgroup "%s" not found.', $head));
  }

}
