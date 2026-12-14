<?php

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

    $existingRows = $build['table']['#rows'];
    $newRows = [];
    $placedFields = [];

    // 1. Place Root (Level 0) fields at the top.
    foreach ($this->levelResolver->getFieldNamesForSubgroup($target_bundle, 'root') as $fieldName) {
      if (isset($existingRows[$fieldName])) {
        $newRows[$fieldName] = $existingRows[$fieldName];
        $placedFields[$fieldName] = TRUE;
      }
    }

    // 2. Render each subgroup row followed by its assigned fields.
    foreach ($this->buildSubgroupTree($bundle->getLevels()) as $subgroup) {
      $subKey = 'subgroup__' . $subgroup->machineName;
      $indent = str_repeat('— ', $subgroup->level);

      $addFieldUrl = Url::fromRoute('field_ui.field_storage_config_add_combi_grp', [
        'combi_grp_type' => $target_bundle,
      ], [
        'query' => ['subgroup' => $subgroup->machineName],
        'attributes' => [
          'class' => ['button', 'button--small', 'use-ajax'],
          'data-dialog-type' => 'modal',
          'data-dialog-options' => '{"width":800}',
        ],
      ]);

      $deleteUrl = Url::fromRoute('combi_grp_manage.delete_subgroup', [
        'combi_grp_type' => $target_bundle,
        'subgroup' => $subgroup->machineName,
      ], [
        'attributes' => [
          'class' => ['use-ajax'],
          'data-dialog-type' => 'modal',
          'data-dialog-options' => '{"width":600}',
        ],
      ]);

      $newRows[$subKey] = [
        'class' => ['combi-grp-subgroup-row', 'combi-grp-level-' . $subgroup->level],
        'style' => 'background-color: var(--color-bg-neutral-subtle, rgba(255, 255, 255, 0.06)); color: inherit; font-weight: 600;',
        'data' => [
          'label' => [
            'data' => [
              '#markup' => new TranslatableMarkup('@indent<strong>@label</strong> <span class="description">(Subgroup · Level @level)</span>', [
                '@indent' => $indent,
                '@label' => $subgroup->label,
                '@level' => $subgroup->level,
              ]),
            ],
          ],
          'field_name' => [
            'data' => [
              '#markup' => '<code>' . htmlspecialchars($subgroup->machineName, ENT_QUOTES, 'UTF-8') . '</code>',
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

      $fieldIndent = str_repeat('— ', $subgroup->level + 1);
      foreach ($this->levelResolver->getFieldNamesForSubgroup($target_bundle, $subgroup->machineName) as $fieldName) {
        if (!isset($existingRows[$fieldName])) {
          continue;
        }
        $placedFields[$fieldName] = TRUE;
        $fieldRow = $existingRows[$fieldName];

        if (isset($fieldRow['data']['label']['data']['#title'])) {
          $fieldRow['data']['label']['data']['#title'] = $fieldIndent . $fieldRow['data']['label']['data']['#title'];
        }
        elseif (isset($fieldRow['data']['label']) && is_string($fieldRow['data']['label'])) {
          $fieldRow['data']['label'] = $fieldIndent . $fieldRow['data']['label'];
        }

        $newRows[$subKey . '__' . $fieldName] = $fieldRow;
      }
    }

    // 3. Keep any unplaced fields visible.
    foreach ($existingRows as $fieldName => $row) {
      if (!isset($placedFields[$fieldName])) {
        $newRows[$fieldName] = $row;
      }
    }

    $build['table']['#rows'] = $newRows;
    return $build;
  }

  /**
   * @param array<string, \Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition> $levels
   * @return \Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition[]
   */
  private function buildSubgroupTree(array $levels, string $parentMachineName = ''): array {
    $ordered = [];
    foreach ($levels as $def) {
      if ($def->level === 0 || $def->machineName === '') {
        continue;
      }
      $currentParent = $def->parentMachineName === 'root' ? '' : $def->parentMachineName;
      if ($currentParent === $parentMachineName) {
        array_push($ordered, $def);
        $children = $this->buildSubgroupTree($levels, $def->machineName);
        if ($children !== []) {
          array_push($ordered, ...$children);
        }
      }
    }
    return $ordered;
  }

}
