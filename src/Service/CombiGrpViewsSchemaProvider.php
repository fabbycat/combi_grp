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
    $revisionKey = $entityType->getKey('revision') ?: 'vid';

    if (!is_string($revisionTable) || $revisionTable === '') {
      return [];
    }

    $data = [];
    $data['combi_grp_tree']['table']['group'] = new TranslatableMarkup('Combi Group Tree');

    // Join closure table from the entity revision table (matching ancestor_vid -> vid).
    $data['combi_grp_tree']['table']['join'][$revisionTable] = [
      'left_field' => $revisionKey,
      'field' => 'ancestor_vid',
      'extra' => [
        [
          'field' => 'entity_type_id',
          'value' => $entityTypeId,
        ],
      ],
    ];

    // 1. Descendants relationship (traverse down the tree).
    $data['combi_grp_tree']['descendant_vid'] = [
      'title' => new TranslatableMarkup('Descendant Combi Group item'),
      'help' => new TranslatableMarkup('Relate a Combi Group item to its nested descendant subgroup items via the closure table.'),
      'relationship' => [
        'base' => $revisionTable,
        'base field' => $revisionKey,
        'id' => 'standard',
        'label' => new TranslatableMarkup('Descendant items'),
      ],
    ];

    // 2. Ancestors relationship (traverse up the tree).
    $data['combi_grp_tree']['ancestor_vid'] = [
      'title' => new TranslatableMarkup('Ancestor Combi Group item'),
      'help' => new TranslatableMarkup('Relate a Combi Group item to its parent and outer ancestor items via the closure table.'),
      'relationship' => [
        'base' => $revisionTable,
        'base field' => $revisionKey,
        'id' => 'standard',
        'label' => new TranslatableMarkup('Ancestor items'),
      ],
    ];

    // 3. Relative closure depth field, filter, and sort (0 = self, 1 = direct child, 2+ = deeper).
    $data['combi_grp_tree']['depth'] = [
      'title' => new TranslatableMarkup('Closure relative depth'),
      'help' => new TranslatableMarkup('Relative distance between ancestor and descendant (0 = self, 1 = direct child).'),
      'field' => ['id' => 'numeric'],
      'filter' => ['id' => 'numeric'],
      'sort' => ['id' => 'standard'],
      'argument' => ['id' => 'numeric'],
    ];

    // 4. Host entity context fields on the closure table.
    $data['combi_grp_tree']['host_type'] = [
      'title' => new TranslatableMarkup('Tree host entity type'),
      'help' => new TranslatableMarkup('The entity type ID of the host entity (e.g. node).'),
      'field' => ['id' => 'standard'],
      'filter' => ['id' => 'string'],
      'argument' => ['id' => 'string'],
    ];

    $data['combi_grp_tree']['host_id'] = [
      'title' => new TranslatableMarkup('Tree host entity ID'),
      'help' => new TranslatableMarkup('The ID of the host entity owning this tree.'),
      'field' => ['id' => 'standard'],
      'filter' => ['id' => 'string'],
      'argument' => ['id' => 'string'],
    ];

    $data['combi_grp_tree']['host_field_name'] = [
      'title' => new TranslatableMarkup('Tree host field name'),
      'help' => new TranslatableMarkup('The field machine name on the host entity.'),
      'field' => ['id' => 'standard'],
      'filter' => ['id' => 'string'],
      'argument' => ['id' => 'string'],
    ];

    return $data;
  }

}
