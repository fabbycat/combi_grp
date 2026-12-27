<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage;

use Drupal\combi_grp\Contract\CombiGrpHierarchyTableHelperInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeBuilderInterface;
use Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\field_ui\FieldConfigListBuilder;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
final class CombiGrpManageFieldListBuilder extends FieldConfigListBuilder {

  protected CombiGrpTypeLevelResolverInterface $levelResolver;

  protected CombiGrpHierarchyTableHelperInterface $tableHelper;

  protected CombiGrpTreeBuilderInterface $treeBuilder;

  public function __construct(
    EntityTypeInterface $entity_type,
    EntityTypeManagerInterface $entity_type_manager,
    FieldTypePluginManagerInterface $field_type_manager,
    EntityFieldManagerInterface $entity_field_manager,
    CombiGrpTypeLevelResolverInterface $levelResolver,
    CombiGrpHierarchyTableHelperInterface $tableHelper,
    CombiGrpTreeBuilderInterface $treeBuilder,
  ) {
    parent::__construct($entity_type, $entity_type_manager, $field_type_manager, $entity_field_manager);
    $this->levelResolver = $levelResolver;
    $this->tableHelper = $tableHelper;
    $this->treeBuilder = $treeBuilder;
  }

  /**
   *
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type) {
    return new static(
      $entity_type,
      $container->get('entity_type.manager'),
      $container->get('plugin.manager.field.field_type'),
      $container->get('entity_field.manager'),
      $container->get(CombiGrpTypeLevelResolverInterface::class),
      $container->get(CombiGrpHierarchyTableHelperInterface::class),
      $container->get(CombiGrpTreeBuilderInterface::class),
    );
  }

  /**
   *
   */
  public function render($entityTypeId = NULL, $bundleId = NULL): array {
    $build = parent::render($entityTypeId, $bundleId);
    if ($entityTypeId !== 'combi_grp' || !is_string($bundleId) || !isset($build['table']['#rows'])) {
      return $build;
    }

    $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($bundleId);
    if (!$bundle instanceof CombiGrpTypeInterface) {
      return $build;
    }

    $existingRows = $build['table']['#rows'];
    $indexed = $this->tableHelper->indexFieldRows($existingRows);
    $newRows = [];
    $placedKeys = [];

    $this->appendSubgroupFields($bundleId, 'root', 0, $indexed, $newRows, $placedKeys);

    foreach ($this->treeBuilder->flattenDefinitionsDepthFirst($bundle->getLevels()) as $subgroup) {
      $newRows['subgroup__' . $subgroup->machineName] = $this->buildSubgroupRow($bundleId, $subgroup);
      $this->appendSubgroupFields($bundleId, $subgroup->machineName, $subgroup->level, $indexed, $newRows, $placedKeys);
    }

    $build['table']['#rows'] = $newRows + array_diff_key($existingRows, $placedKeys);
    return $build;
  }

  /**
   *
   */
  private function appendSubgroupFields(
    string $bundleId,
    string $subgroupName,
    int $indentLevel,
    array $indexed,
    array &$newRows,
    array &$placedKeys,
  ): void {
    foreach ($this->levelResolver->getFieldNamesForSubgroup($bundleId, $subgroupName) as $fieldName) {
      if (!isset($indexed['rows'][$fieldName])) {
        continue;
      }

      $origKey = $indexed['keys'][$fieldName];
      $placedKeys[$origKey] = TRUE;
      $row = $indexed['rows'][$fieldName];
      $key = $indentLevel === 0 ? $origKey : 'subgroup__' . $subgroupName . '__' . $fieldName;
      $newRows[$key] = $indentLevel > 0 ? $this->decorateNestedFieldRow($row, $indentLevel) : $row;
    }
  }

  /**
   *
   */
  private function buildSubgroupRow(string $bundleId, CombiGrpLevelDefinition $subgroup): array {
    return [
      'class' => ['combi-grp-subgroup-row', 'combi-grp-level-' . $subgroup->level],
      'style' => 'background-color: var(--color-bg-neutral-subtle, rgba(255, 255, 255, 0.06)); color: inherit; font-weight: 600;',
      'data' => [
        'label' => [
          'style' => $this->tableHelper->buildPaddingStyle($subgroup->level - 1),
          'data' => [
            '#markup' => new TranslatableMarkup('@prefix<strong>@label</strong> <span class="description">(<code>@machine</code> · Level @level)</span>', [
              '@prefix' => $this->tableHelper->buildSubgroupPrefix($subgroup),
              '@label' => $subgroup->label,
              '@machine' => $subgroup->machineName,
              '@level' => $subgroup->level,
            ]),
          ],
        ],
        'field_type' => new TranslatableMarkup('Subgroup wrapper'),
        'operations' => ['data' => $this->buildSubgroupOperations($bundleId, $subgroup)],
      ],
    ];
  }

  /**
   *
   */
  private function buildSubgroupOperations(string $bundleId, CombiGrpLevelDefinition $subgroup): array {
    return [
      '#type' => 'operations',
      '#links' => [
        'add_field' => $this->tableHelper->buildModalOperationLink(
          new TranslatableMarkup('+ Add field'),
          'field_ui.field_storage_config_add_combi_grp',
          ['combi_grp_type' => $bundleId],
          ['subgroup' => $subgroup->machineName],
          800,
        ),
        'delete' => $this->tableHelper->buildModalOperationLink(
          new TranslatableMarkup('Delete'),
          'combi_grp_manage.delete_subgroup',
          ['combi_grp_type' => $bundleId, 'subgroup' => $subgroup->machineName],
          [],
          600,
        ),
      ],
    ];
  }

  /**
   *
   */
  private function decorateNestedFieldRow(array $row, int $indentLevel): array {
    $row['class'][] = 'combi-grp-nested-field';
    $padding = $this->tableHelper->buildPaddingStyle($indentLevel);
    $labelCell = $row['data']['label'] ?? NULL;

    if (is_string($labelCell)) {
      $row['data']['label'] = ['style' => $padding, 'data' => ['#markup' => '— ' . $labelCell]];
      return $row;
    }

    if (is_array($labelCell) && is_array($labelCell['data'] ?? NULL)) {
      $row['data']['label']['style'] = $padding;
      foreach (['#title', '#markup'] as $renderKey) {
        if (isset($row['data']['label']['data'][$renderKey])) {
          $row['data']['label']['data'][$renderKey] = '— ' . $row['data']['label']['data'][$renderKey];
          break;
        }
      }
    }

    return $row;
  }

}
