<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

use Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 *
 */
interface CombiGrpHierarchyTableHelperInterface {

  /**
   * Builds a Drupal operations link array that opens a route in a modal dialog.
   *
   * @param array<string, mixed> $routeParams
   * @param array<string, mixed> $query
   *
   * @return array<string, mixed>
   */
  public function buildModalOperationLink(
    TranslatableMarkup|string $title,
    string $routeName,
    array $routeParams,
    array $query = [],
    int $width = 800,
  ): array;

  /**
   *
   */
  public function buildSubgroupPrefix(CombiGrpLevelDefinition $subgroup): string;

  /**
   * Builds indented select/radio options for all subgroups under a root label.
   *
   * @param array<string, \Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition> $definitions
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup|string>
   */
  public function buildSubgroupSelectOptions(
    array $definitions,
    TranslatableMarkup|string $rootLabel,
    string $rootKey = 'root',
  ): array;

  /**
   *
   */
  public function buildPaddingStyle(int $depthSteps, int $stepPx = 24): string;

  /**
   * Indexes Drupal Field UI table rows by short field machine name.
   *
   * @param array<string, array<string, mixed>> $rows
   *
   * @return array{rows: array<string, array<string, mixed>>, keys: array<string, string>}
   */
  public function indexFieldRows(array $rows): array;

  /**
   * Filters a Field UI new_storage_type #options array (both grouped and flat)
   * using a callback: fn(string $fieldTypeId, string $categoryId): bool.
   *
   * @param array<string|int, mixed> $options
   * @param callable(string, string): bool $isAllowed
   *
   * @return array<string|int, mixed>
   */
  public function filterFieldStorageOptions(array $options, callable $isAllowed): array;

}
