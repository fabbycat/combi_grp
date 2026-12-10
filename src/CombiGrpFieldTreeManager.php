<?php

declare(strict_types=1);

namespace Drupal\combi_grp;

use Drupal\combi_grp\Field\CombiGrpSubfieldDefinition;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\field\FieldStorageConfigInterface;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\Core\TypedData\TypedDataManagerInterface;

/**
 * Manages hierarchical tree flattening, hydration, schema, and graph rules.
 */
class CombiGrpFieldTreeManager implements CombiGrpFieldTreeManagerInterface {

  use StringTranslationTrait;

  public function __construct(
    protected FieldTypePluginManagerInterface $fieldTypeManager,
    protected TypedDataManagerInterface $typedDataManager,
    protected EntityFieldManagerInterface $entityFieldManager,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function createInMemoryFieldConfig(string $subfieldName, array $subfieldConfig, string $targetEntityType = 'node'): FieldConfig {
    $storageDef = $this->createSubfieldStorageDefinition($subfieldName, $subfieldConfig);
    $type = $storageDef->getType();

    $defaultStorageSettings = $this->fieldTypeManager->getDefaultStorageSettings($type);
    $storageSettings = ($subfieldConfig['storage_settings'] ?? []) + $defaultStorageSettings;

    $defaultFieldSettings = $this->fieldTypeManager->getDefaultFieldSettings($type);
    $fieldSettings = ($subfieldConfig['field_settings'] ?? []) + $defaultFieldSettings;

    if ($type === 'entity_reference') {
      $targetType = $storageDef->getSetting('target_type');
      if (!empty($targetType)) {
        $storageSettings['target_type'] = $targetType;
        if (empty($fieldSettings['handler']) || $fieldSettings['handler'] === 'default') {
          $fieldSettings['handler'] = 'default:' . $targetType;
        }
      }
    }

    $fieldStorage = FieldStorageConfig::create([
      'field_name' => $subfieldName,
      'entity_type' => $targetEntityType,
      'type' => $type,
      'cardinality' => (int) ($subfieldConfig['cardinality'] ?? 1),
      'settings' => $storageSettings,
    ]);

    return FieldConfig::create([
      'field_storage' => $fieldStorage,
      'bundle' => $targetEntityType,
      'label' => $subfieldConfig['label'] ?? $subfieldName,
      'description' => $subfieldConfig['description'] ?? '',
      'required' => (bool) ($subfieldConfig['required'] ?? FALSE),
      'settings' => $fieldSettings,
      'default_value' => $subfieldConfig['default_value'] ?? [],
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getSubtreeDepth(string $nodeId, callable $childrenResolver): int {
    return $this->measureDepthWithResolver($nodeId, $childrenResolver, []);
  }

  /**
   * Recursively measures subtree depth using a child-ID resolver callback.
   *
   * @param string $nodeId
   *   The current node ID.
   * @param callable $childrenResolver
   *   Callback `fn(string $id): string[]` returning direct child IDs.
   * @param array<string, bool> $visited
   *   Cycle guard map of visited node IDs.
   *
   * @return int
   *   The maximum depth starting from $nodeId.
   */
  protected function measureDepthWithResolver(string $nodeId, callable $childrenResolver, array $visited): int {
    if (isset($visited[$nodeId])) {
      return 0;
    }
    $visited[$nodeId] = TRUE;

    $maxChildDepth = 0;
    foreach ($childrenResolver($nodeId) as $childId) {
      $maxChildDepth = max($maxChildDepth, $this->measureDepthWithResolver($childId, $childrenResolver, $visited));
    }

    return 1 + $maxChildDepth;
  }

  /**
   * {@inheritdoc}
   */
  public function createSubfieldStorageDefinition(string $subfieldName, array $subfieldConfig): BaseFieldDefinition {

    $type = $subfieldConfig['type'];
    if ($type === 'media') {
      $type = 'entity_reference';
      $subfieldConfig['storage_settings']['target_type'] = 'media';
    }

    $defaultStorageSettings = $this->fieldTypeManager->getDefaultStorageSettings($type);
    $defaultFieldSettings = $this->fieldTypeManager->getDefaultFieldSettings($type);
    $mergedSettings = ($subfieldConfig['storage_settings'] ?? [])
      + $defaultStorageSettings
      + ($subfieldConfig['field_settings'] ?? [])
      + $defaultFieldSettings;

    if ($type === 'entity_reference' && !empty($mergedSettings['target_type'])) {
      if (empty($mergedSettings['handler']) || $mergedSettings['handler'] === 'default') {
        $mergedSettings['handler'] = 'default:' . $mergedSettings['target_type'];
      }
    }

    $definition = CombiGrpSubfieldDefinition::create($type)
      ->setName($subfieldName)
      ->setLabel($subfieldConfig['label'] ?? $subfieldName)
      ->setDescription($subfieldConfig['description'] ?? '')
      ->setRequired((bool) ($subfieldConfig['required'] ?? FALSE))
      ->setCardinality((int) ($subfieldConfig['cardinality'] ?? 1))
      ->setSettings($mergedSettings);

    if (!empty($mergedSettings['target_type'])) {
      $definition->setSetting('target_type', $mergedSettings['target_type']);
    }

    if (!empty($subfieldConfig['default_value'])) {
      $definition->setDefaultValue($subfieldConfig['default_value']);
    }

    return $definition;
  }

  /**
   * Resolves unique SQL column names for each leaf subfield property.
   *
   * Uses {subfield}_{property} without ancestor path prefixes. If two subgroups
   * define the same subfield name with incompatible SQL column specs, a
   * numeric suffix (_2, _3, ...) is appended to the colliding path.
   *
   * @param array<string, mixed> $subfields
   *   The expanded subfields tree.
   * @param string $pathPrefix
   *   Internal dot-separated path prefix during recursion.
   * @param array<string, array<string, mixed>> $columns
   *   Accumulated SQL column definitions keyed by column name.
   * @param array<string, array<string, string>> $columnMap
   *   Map of [dotPath][propertyName] => resolvedSqlColumnName.
   */
  protected function resolveColumnMap(array $subfields, string $pathPrefix = '', array &$columns = [], array &$columnMap = []): void {
    foreach ($subfields as $subfieldName => $config) {
      $dotPath = $pathPrefix === '' ? $subfieldName : $pathPrefix . '.' . $subfieldName;

      if (($config['type'] ?? '') === 'combi_group' || (!empty($config['nested_subfields']) && is_array($config['nested_subfields']))) {
        if (!empty($config['nested_subfields']) && is_array($config['nested_subfields'])) {
          $this->resolveColumnMap($config['nested_subfields'], $dotPath, $columns, $columnMap);
        }
        continue;
      }

      $storageDef = $this->createSubfieldStorageDefinition($subfieldName, $config);
      $subSchema = $this->fieldTypeManager->createInstance($storageDef->getType(), [
        'name' => $subfieldName,
        'parent' => NULL,
        'field_definition' => $storageDef,
      ])->schema($storageDef);

      foreach ($subSchema['columns'] ?? [] as $propName => $colSpec) {
        $colSpec['not null'] = FALSE;
        $baseColName = $subfieldName . '_' . $propName;
        $candidate = $baseColName;
        $suffix = 2;

        while (isset($columns[$candidate]) && $columns[$candidate] != $colSpec) {
          $candidate = $baseColName . '_' . $suffix;
          $suffix++;
        }

        $columns[$candidate] = $colSpec;
        $columnMap[$dotPath][$propName] = $candidate;
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function buildDynamicSchema(array $subfields, string $prefix = ''): array {
    $columns = [
      'item_id' => [
        'type' => 'varchar',
        'length' => 128,
        'not null' => TRUE,
        'default' => '',
      ],
      'parent_id' => [
        'type' => 'varchar',
        'length' => 128,
        'not null' => FALSE,
      ],
      'subfield' => [
        'type' => 'varchar',
        'length' => 32,
        'not null' => FALSE,
      ],
      'sub_delta' => [
        'type' => 'int',
        'unsigned' => TRUE,
        'not null' => TRUE,
        'default' => 0,
      ],
    ];

    $columnMap = [];
    $this->resolveColumnMap($subfields, '', $columns, $columnMap);

    return [
      'columns' => $columns,
      'indexes' => [
        'item_id' => ['item_id'],
        'parent_id' => ['parent_id'],
        'parent_subfield' => ['parent_id', 'subfield'],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildDynamicProperties(array $subfields, string $prefix = ''): array {
    $properties = [
      'item_id' => DataDefinition::create('string')
        ->setLabel($this->t('Item ID'))
        ->setRequired(TRUE),
      'parent_id' => DataDefinition::create('string')
        ->setLabel($this->t('Parent ID'))
        ->setRequired(FALSE),
      'subfield' => DataDefinition::create('string')
        ->setLabel($this->t('Subfield name'))
        ->setRequired(FALSE),
      'sub_delta' => DataDefinition::create('integer')
        ->setLabel($this->t('Sub-delta'))
        ->setRequired(TRUE),
    ];

    $columns = [];
    $columnMap = [];
    $this->resolveColumnMap($subfields, '', $columns, $columnMap);
    $this->collectDynamicProperties($subfields, '', $columnMap, $properties);

    return $properties;
  }

  /**
   * Recursively registers TypedData property definitions using resolved columns.
   */
  protected function collectDynamicProperties(array $subfields, string $pathPrefix, array $columnMap, array &$properties): void {
    foreach ($subfields as $subfieldName => $config) {
      $dotPath = $pathPrefix === '' ? $subfieldName : $pathPrefix . '.' . $subfieldName;

      if (($config['type'] ?? '') === 'combi_group' || (!empty($config['nested_subfields']) && is_array($config['nested_subfields']))) {
        if (!empty($config['nested_subfields']) && is_array($config['nested_subfields'])) {
          $this->collectDynamicProperties($config['nested_subfields'], $dotPath, $columnMap, $properties);
        }
        continue;
      }

      $storageDef = $this->createSubfieldStorageDefinition($subfieldName, $config);
      $subProps = $storageDef->getPropertyDefinitions();

      foreach ($subProps as $propName => $propDef) {
        if ($propDef->isComputed()) {
          continue;
        }
        $colName = $columnMap[$dotPath][$propName] ?? ($subfieldName . '_' . $propName);
        if (!isset($properties[$colName])) {
          $dataType = $propDef->getDataType();
          $definition = $dataType === 'map'
          ? MapDataDefinition::create()
          : DataDefinition::create($dataType);
          $properties[$colName] = $definition
            ->setLabel($propDef->getLabel())
            ->setRequired(FALSE);
        }
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function flattenTreesToRows(array $trees, array $subfields): array {
    $columns = [];
    $columnMap = [];
    $this->resolveColumnMap($subfields, '', $columns, $columnMap);

    $rows = [];
    foreach (array_values($trees) as $rootDelta => $tree) {
      $rootId = 'root_' . $rootDelta;
      $rows[] = [
        'item_id' => $rootId,
        'parent_id' => NULL,
        'subfield' => NULL,
        'sub_delta' => $rootDelta,
      ];
      $this->flattenBranch($tree, $subfields, $rootId, '', $columnMap, $rows);
    }
    return $rows;
  }

  /**
   * Flattens a branch using parent_id + subfield and short {subfield}_{prop} columns.
   */
  protected function flattenBranch(array $branch, array $subfields, string $parentId, string $pathPrefix, array $columnMap, array &$rows): void {
    foreach ($subfields as $subfieldName => $config) {
      if (empty($branch[$subfieldName]) || !is_array($branch[$subfieldName])) {
        continue;
      }

      $dotPath = $pathPrefix === '' ? $subfieldName : $pathPrefix . '.' . $subfieldName;
      $deltaList = array_values($branch[$subfieldName]);

      foreach ($deltaList as $subDelta => $itemValues) {
        if (!is_array($itemValues)) {
          continue;
        }
        $nodeId = $parentId . '.' . $subfieldName . '.' . $subDelta;

        if (($config['type'] ?? '') === 'combi_group' || (!empty($config['nested_subfields']) && is_array($config['nested_subfields']))) {
          $rows[] = [
            'item_id' => $nodeId,
            'parent_id' => $parentId,
            'subfield' => $subfieldName,
            'sub_delta' => $subDelta,
          ];
          if (!empty($config['nested_subfields']) && is_array($config['nested_subfields'])) {
            $this->flattenBranch($itemValues, $config['nested_subfields'], $nodeId, $dotPath, $columnMap, $rows);
          }
        }
        else {
          $row = [
            'item_id' => $nodeId,
            'parent_id' => $parentId,
            'subfield' => $subfieldName,
            'sub_delta' => $subDelta,
          ];
          $hasData = FALSE;
          foreach ($itemValues as $propName => $propVal) {
            if ($propVal !== NULL && $propVal !== '') {
              $colName = $columnMap[$dotPath][$propName] ?? ($subfieldName . '_' . $propName);
              $row[$colName] = $propVal;
              $hasData = TRUE;
            }
          }
          if ($hasData) {
            $rows[] = $row;
          }
        }
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function buildTreesFromList(FieldItemListInterface $items, array $subfields): array {
    $rows = [];
    foreach ($items as $item) {
      $val = $item->getValue();
      if (!empty($val['item_id'])) {
        $rows[] = $val;
      }
    }
    if (empty($rows)) {
      return [];
    }
    $columns = [];
    $columnMap = [];
    $this->resolveColumnMap($subfields, '', $columns, $columnMap);
    $nodesById = [];
    foreach ($rows as $row) {
      $nodesById[$row['item_id']] = [
        'row' => $row,
        'children' => [],
      ];
    }
    $roots = [];
    foreach ($nodesById as &$node) {
      $parentId = $node['row']['parent_id'] ?? NULL;
      if ($parentId === NULL || $parentId === '' || !isset($nodesById[$parentId])) {
        $roots[(int) ($node['row']['sub_delta'] ?? 0)] = &$node;
      }
      else {
        $nodesById[$parentId]['children'][] = &$node;
      }
    }
    unset($node);
    ksort($roots);
    $trees = [];
    foreach ($roots as $rootNode) {
      $trees[] = $this->hydrateBranch($rootNode, $subfields, '', $columnMap);
    }
    return $trees;
  }

  /**
   * Hydrates a tree branch by traversing parent_id -> children filtered by subfield.
   */
  protected function hydrateBranch(array $node, array $subfields, string $pathPrefix, array $columnMap): array {
    $result = [];
    $parentId = $node['row']['item_id'];
    foreach ($subfields as $subfieldName => $config) {
      $dotPath = $pathPrefix === '' ? $subfieldName : $pathPrefix . '.' . $subfieldName;
      $expectedPrefix = $parentId . '.' . $subfieldName . '.';
      $matchingChildren = [];
      foreach ($node['children'] as $childNode) {
        $childSubfield = $childNode['row']['subfield'] ?? NULL;
        $childId = $childNode['row']['item_id'];
        if ($childSubfield === $subfieldName || ($childSubfield === NULL && str_starts_with($childId, $expectedPrefix))) {
          $matchingChildren[(int) ($childNode['row']['sub_delta'] ?? 0)] = $childNode;
        }
      }
      if (empty($matchingChildren)) {
        continue;
      }
      ksort($matchingChildren);
      foreach ($matchingChildren as $childNode) {
        if (($config['type'] ?? '') === 'combi_group' || (!empty($config['nested_subfields']) && is_array($config['nested_subfields']))) {
          if (!empty($config['nested_subfields']) && is_array($config['nested_subfields'])) {
            $result[$subfieldName][] = $this->hydrateBranch($childNode, $config['nested_subfields'], $dotPath, $columnMap);
          }
        }
        else {
          $itemValues = [];
          $propColumns = $columnMap[$dotPath] ?? [];
          if (!empty($propColumns)) {
            foreach ($propColumns as $propName => $colKey) {
              if (array_key_exists($colKey, $childNode['row']) && $childNode['row'][$colKey] !== NULL) {
                $itemValues[$propName] = $childNode['row'][$colKey];
              }
            }
          }
          else {
            $fallbackPrefix = $subfieldName . '_';
            foreach ($childNode['row'] as $colKey => $colVal) {
              if (str_starts_with($colKey, $fallbackPrefix) && $colVal !== NULL) {
                $propName = substr($colKey, strlen($fallbackPrefix));
                $itemValues[$propName] = $colVal;
              }
            }
          }
          if (!empty($itemValues)) {
            $result[$subfieldName][] = $itemValues;
          }
        }
      }
    }
    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function syncAttachedFieldStorage(string $derivativeFieldType): void {
    $storageMap = $this->entityFieldManager->getFieldMapByFieldType($derivativeFieldType);
    foreach ($storageMap as $entityTypeId => $fields) {
      foreach (array_keys($fields) as $fieldName) {
        $storage = $this->entityTypeManager->getStorage('field_storage_config')->load($entityTypeId . '.' . $fieldName);
        if ($storage instanceof FieldStorageConfigInterface) {
          $this->entityTypeManager->getStorage('field_storage_config')->resetCache([$storage->id()]);
        }
      }
    }
    $this->entityFieldManager->clearCachedFieldDefinitions();
  }

  /**
   * {@inheritdoc}
   */
  public function wouldCreateCycle(string $parentId, string $candidateChildId, callable $childrenResolver): bool {
    if ($parentId === $candidateChildId) {
      return TRUE;
    }

    $visited = [];
    $stack = [$candidateChildId];
    while (!empty($stack)) {
      $current = array_pop($stack);
      if ($current === $parentId) {
        return TRUE;
      }
      if (isset($visited[$current])) {
        continue;
      }
      $visited[$current] = TRUE;
      foreach ($childrenResolver($current) as $next) {
        $stack[] = $next;
      }
    }

    return FALSE;
  }

  /**
   * • {@inheritdoc}
   */
  public function calculateSubtreeDepth(string $typeId, array $adjacency, array $visited = []): int {
    if (isset($visited[$typeId])) {
      return 0;
    }
    $visited[$typeId] = TRUE;
    $maxChildDepth = 0;
    foreach ($adjacency[$typeId] ?? [] as $childId) {
      $maxChildDepth = max($maxChildDepth, $this->calculateSubtreeDepth($childId, $adjacency, $visited));
    }
    return 1 + $maxChildDepth;
  }

}
