<?php

declare(strict_types=1);

declare(strict_types=1);

namespace Drupal\combi_grp_manage;

use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\field_ui\FieldConfigListBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
final class CombiGrpManageFieldListBuilder extends FieldConfigListBuilder {

  private CombiGrpTypeLevelResolverInterface $levelResolver;

  /**
   *
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    $instance = parent::createInstance($container, $entity_type);
    $instance->levelResolver = $container->get(CombiGrpTypeLevelResolverInterface::class);
    return $instance;
  }

  /**
   *
   */
  public function render($target_entity_type_id = NULL, $target_bundle = NULL): array {
    $build = parent::render($target_entity_type_id, $target_bundle);

    if ($target_entity_type_id !== 'combi_grp' || $target_bundle === NULL || !isset($build['table']['#rows'])) {
      return $build;
    }

    $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($target_bundle);
    if (!$bundle instanceof CombiGrpTypeInterface) {
      return $build;
    }

    // Index existing rows by short field_name (Drupal keys them as "combi_grp.{bundle}.{field_name}").
    $existingRows = $build['table']['#rows'];
    $rowsByFieldName = [];
    $rowKeyByFieldName = [];

    foreach ($existingRows as $rowKey => $row) {
      $parts = explode('.', (string) $rowKey);
      $shortName = end($parts);
      $rowsByFieldName[$shortName] = $row;
      $rowKeyByFieldName[$shortName] = $rowKey;
    }

    $newRows = [];
    $placedKeys = [];

    // 1. Place Root (Level 0) fields at the top with no indentation.
    foreach ($this->levelResolver->getFieldNamesForSubgroup($target_bundle, 'root') as $fieldName) {
      if (isset($rowsByFieldName[$fieldName])) {
        $origKey = $rowKeyByFieldName[$fieldName];
        $newRows[$origKey] = $rowsByFieldName[$fieldName];
        $placedKeys[$origKey] = TRUE;
      }
    }

    // 2. Recursively render each subgroup -> its fields -> its child subgroups.
    $this->appendSubgroupBranch(
      levels: $bundle->getLevels(),
      parentMachineName: '',
      targetBundle: $target_bundle,
      rowsByFieldName: $rowsByFieldName,
      rowKeyByFieldName: $rowKeyByFieldName,
      newRows: $newRows,
      placedKeys: $placedKeys,
    );

    // 3. Keep any unassigned fields visible at the bottom.
    foreach ($existingRows as $origKey => $row) {
      if (!isset($placedKeys[$origKey])) {
        $newRows[$origKey] = $row;
      }
    }

    $build['table']['#rows'] = $newRows;
    return $build;
  }

  /**
   * Recursively appends a subgroup row, its direct fields, and its nested child subgroups.
   *
   * @param array<string, \Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition> $levels
   */
  private function appendSubgroupBranch(
    array $levels,
    string $parentMachineName,
    string $targetBundle,
    array $rowsByFieldName,
    array $rowKeyByFieldName,
    array &$newRows,
    array &$placedKeys,
  ): void {
    foreach ($levels as $subgroup) {
      if ($subgroup->level === 0 || $subgroup->machineName === '') {
        continue;
      }

      $currentParent = $subgroup->parentMachineName === 'root' ? '' : $subgroup->parentMachineName;
      if ($currentParent !== $parentMachineName) {
        continue;
      }

      $subKey = 'subgroup__' . $subgroup->machineName;
      $subPaddingPx = max(0, ($subgroup->level - 1) * 24);
      $subPrefix = $subgroup->level > 1 ? str_repeat('— ', $subgroup->level - 1) : '';

      $addFieldUrl = Url::fromRoute('field_ui.field_storage_config_add_combi_grp', [
        'combi_grp_type' => $targetBundle,
      ], [
        'query' => ['subgroup' => $subgroup->machineName],
        'attributes' => [
          'class' => ['button', 'button--small', 'use-ajax'],
          'data-dialog-type' => 'modal',
          'data-dialog-options' => '{"width":800}',
        ],
      ]);

      $deleteUrl = Url::fromRoute('combi_grp_manage.delete_subgroup', [
        'combi_grp_type' => $targetBundle,
        'subgroup' => $subgroup->machineName,
      ], [
        'attributes' => [
          'class' => ['use-ajax'],
          'data-dialog-type' => 'modal',
          'data-dialog-options' => '{"width":600}',
        ],
      ]);

      // Match Drupal 12's exact 3-column table structure: label, field_type, operations.
      $newRows[$subKey] = [
        'class' => ['combi-grp-subgroup-row', 'combi-grp-level-' . $subgroup->level],
        'style' => 'background-color: var(--color-bg-neutral-subtle, rgba(255, 255, 255, 0.06)); color: inherit; font-weight: 600;',
        'data' => [
          'label' => [
            'style' => 'padding-left: ' . $subPaddingPx . 'px;',
            'data' => [
              '#markup' => new TranslatableMarkup('@prefix<strong>@label</strong> <span class="description">(<code>@machine</code> · Level @level)</span>', [
                '@prefix' => $subPrefix,
                '@label' => $subgroup->label,
                '@machine' => $subgroup->machineName,
                '@level' => $subgroup->level,
              ]),
            ],
          ],
          'field_type' => new TranslatableMarkup('Subgroup wrapper'),
          'operations' => [
            'data' => [
              '#type' => 'operations',
              '#links' => [
                'add_field' => [
                  'title' => new TranslatableMarkup('+ Add field'),
                  'url' => $addFieldUrl,
                ],
                'delete' => [
                  'title' => new TranslatableMarkup('Delete'),
                  'url' => $deleteUrl,
                ],
              ],
            ],
          ],
        ],
      ];

      // Render direct fields belonging to this subgroup, indented one step deeper than the subgroup.
      $fieldPaddingPx = $subgroup->level * 24;
      foreach ($this->levelResolver->getFieldNamesForSubgroup($targetBundle, $subgroup->machineName) as $fieldName) {
        if (!isset($rowsByFieldName[$fieldName])) {
          continue;
        }

        $origKey = $rowKeyByFieldName[$fieldName];
        $placedKeys[$origKey] = TRUE;
        $fieldRow = $rowsByFieldName[$fieldName];

        $fieldRow['class'][] = 'combi-grp-nested-field';
        if (isset($fieldRow['data']['label']['data']) && is_array($fieldRow['data']['label']['data'])) {
          $fieldRow['data']['label']['style'] = 'padding-left: ' . $fieldPaddingPx . 'px;';
          if (isset($fieldRow['data']['label']['data']['#title'])) {
            $fieldRow['data']['label']['data']['#title'] = '— ' . $fieldRow['data']['label']['data']['#title'];
          }
          elseif (isset($fieldRow['data']['label']['data']['#markup'])) {
            $fieldRow['data']['label']['data']['#markup'] = '— ' . $fieldRow['data']['label']['data']['#markup'];
          }
        }
        elseif (isset($fieldRow['data']['label']) && is_string($fieldRow['data']['label'])) {
          $fieldRow['data']['label'] = [
            'style' => 'padding-left: ' . $fieldPaddingPx . 'px;',
            'data' => ['#markup' => '— ' . $fieldRow['data']['label']],
          ];
        }

        $newRows[$subKey . '__' . $fieldName] = $fieldRow;
      }

      // Recursively render any child subgroups nested inside this subgroup.
      $this->appendSubgroupBranch(
        levels: $levels,
        parentMachineName: $subgroup->machineName,
        targetBundle: $targetBundle,
        rowsByFieldName: $rowsByFieldName,
        rowKeyByFieldName: $rowKeyByFieldName,
        newRows: $newRows,
        placedKeys: $placedKeys,
      );
    }
  }

}
