<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpViewsSchemaProviderInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 *
 */
final readonly class CombiGrpViewsSchemaProvider implements CombiGrpViewsSchemaProviderInterface {

  /**
   *
   */
  public function buildClosureViewsData(EntityTypeInterface $entityType): array {
    $entityTypeId = $entityType->id();
    $revisionTable = $entityType->getRevisionDataTable() ?? $entityType->getRevisionTable();
    $revisionKey = $entityType->getKey('revision');
    if ($revisionTable === NULL || !$revisionKey) {
      return [];
    }

    return [
      'combi_grp_tree' => [
        'table' => [
          'group' => new TranslatableMarkup('Combi Group Hierarchy'),
          'join' => $this->buildClosureJoin($entityTypeId, $revisionTable, (string) $revisionKey),
        ],
        ...$this->buildClosureRelationFields($entityTypeId, $revisionTable, (string) $revisionKey),
        ...$this->buildClosureMetricFields(),
      ],
    ];
  }

  /**
   *
   */
  private function buildClosureJoin(string $entityTypeId, string $revisionTable, string $revisionKey): array {
    return [
      $revisionTable => [
        'left_field' => $revisionKey,
        'field' => 'descendant_vid',
        'extra' => [['field' => 'entity_type', 'value' => $entityTypeId]],
      ],
    ];
  }

  /**
   *
   */
  private function buildClosureRelationFields(string $entityTypeId, string $revisionTable, string $revisionKey): array {
    return [
      'ancestor_vid' => [
        'title' => new TranslatableMarkup('Ancestor item revision'),
        'help' => new TranslatableMarkup('Relates a Combi Group item to any ancestor in its hierarchy.'),
        'relationship' => [
          'base' => $revisionTable,
          'base field' => $revisionKey,
          'id' => 'standard',
          'label' => new TranslatableMarkup('Combi Group ancestor'),
          'extra' => [['table' => 'combi_grp_tree', 'field' => 'entity_type', 'value' => $entityTypeId]],
        ],
      ],
      'descendant_vid' => [
        'title' => new TranslatableMarkup('Descendant item revision'),
        'help' => new TranslatableMarkup('Relates a Combi Group item to any nested descendant in its hierarchy.'),
        'relationship' => [
          'base' => $revisionTable,
          'base field' => $revisionKey,
          'id' => 'standard',
          'label' => new TranslatableMarkup('Combi Group descendant'),
          'extra' => [['table' => 'combi_grp_tree', 'field' => 'entity_type', 'value' => $entityTypeId]],
        ],
      ],
    ];
  }

  /**
   *
   */
  private function buildClosureMetricFields(): array {
    return [
      'depth' => [
        'title' => new TranslatableMarkup('Hierarchy depth'),
        'help' => new TranslatableMarkup('Relative depth between ancestor and descendant (0 = self, 1 = direct child).'),
        'field' => ['id' => 'numeric'],
        'filter' => ['id' => 'numeric'],
        'sort' => ['id' => 'standard'],
      ],
      'weight' => [
        'title' => new TranslatableMarkup('Branch sort weight'),
        'help' => new TranslatableMarkup('Sibling ordering weight inside the closure table.'),
        'field' => ['id' => 'numeric'],
        'sort' => ['id' => 'standard'],
      ],
    ];
  }

}
