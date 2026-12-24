<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpHierarchyTableHelperInterface;
use Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 *
 */
final readonly class CombiGrpHierarchyTableHelper implements CombiGrpHierarchyTableHelperInterface {

  public function __construct(
    #[Autowire(service: 'plugin.manager.field.field_type')]
    private FieldTypePluginManagerInterface $fieldTypeManager,
  ) {}

  /**
   *
   */
  public function buildSubgroupPrefix(CombiGrpLevelDefinition $subgroup): string {
    return $subgroup->level > 1 ? str_repeat('— ', $subgroup->level - 1) : '';
  }

  /**
   *
   */
  public function filterFieldStorageOptions(array $options, callable $isAllowed): array {
    $definitions = $this->fieldTypeManager->getUiDefinitions();
    $filtered = [];

    foreach ($options as $groupOrKey => $value) {
      if (!is_array($value)) {
        $typeId = (string) $groupOrKey;
        if ($isAllowed($typeId, $this->resolveFieldCategory($definitions, $typeId))) {
          $filtered[$groupOrKey] = $value;
        }
        continue;
      }

      $kept = [];
      foreach ($value as $typeKey => $label) {
        $typeId = (string) $typeKey;
        if ($isAllowed($typeId, $this->resolveFieldCategory($definitions, $typeId))) {
          $kept[$typeKey] = $label;
        }
      }

      if ($kept !== []) {
        $filtered[$groupOrKey] = $kept;
      }
    }

    return $filtered;
  }

  /**
   * @param array<string, array<string, mixed>> $definitions
   */
  private function resolveFieldCategory(array $definitions, string $typeId): string {
    $rawCategory = (string) ($definitions[$typeId]['category'] ?? '');
    return $rawCategory !== '' ? $rawCategory : 'other';
  }

  /**
   *
   */
  public function buildSubgroupSelectOptions(
    array $definitions,
    TranslatableMarkup|string $rootLabel,
    string $rootKey = 'root',
  ): array {
    $options = [$rootKey => $rootLabel];

    foreach ($definitions as $def) {
      if ($def->level === 0 || $def->machineName === '') {
        continue;
      }
      $indent = str_repeat('— ', $def->level);
      $options[$def->machineName] = new TranslatableMarkup('@indent@label (Level @level)', [
        '@indent' => $indent,
        '@label' => $def->label,
        '@level' => $def->level,
      ]);
    }

    return $options;
  }

  /**
   *
   */
  public function buildPaddingStyle(int $depthSteps, int $stepPx = 24): string {
    $pixels = max(0, $depthSteps * $stepPx);
    return 'padding-left: ' . $pixels . 'px;';
  }

  /**
   *
   */
  public function indexFieldRows(array $rows): array {
    $indexedRows = [];
    $indexedKeys = [];

    foreach ($rows as $rowKey => $row) {
      $parts = explode('.', (string) $rowKey);
      $shortName = (string) end($parts);
      $indexedRows[$shortName] = $row;
      $indexedKeys[$shortName] = (string) $rowKey;
    }

    return [
      'rows' => $indexedRows,
      'keys' => $indexedKeys,
    ];
  }

  /**
   *
   */
  public function buildModalOperationLink(
    TranslatableMarkup|string $title,
    string $routeName,
    array $routeParams,
    array $query = [],
    int $width = 800,
  ): array {
    return [
      'title' => $title,
      'url' => new Url($routeName, $routeParams, [
        'query' => $query,
        'attributes' => [
          'class' => ['use-ajax'],
          'data-dialog-type' => 'modal',
          'data-dialog-options' => '{"width":' . $width . '}',
        ],
      ]),
    ];
  }

}
