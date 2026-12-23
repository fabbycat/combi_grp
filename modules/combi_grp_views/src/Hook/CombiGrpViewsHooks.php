<?php

declare(strict_types=1);

namespace Drupal\combi_grp_views\Hook;

use Drupal\combi_grp\Contract\CombiGrpViewsSchemaProviderInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 *
 */
final readonly class CombiGrpViewsHooks {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CombiGrpViewsSchemaProviderInterface $viewsSchemaProvider,
  ) {}

  /**
 *
 */
  #[Hook('views_data')]
  public function viewsData(): array {
    $data = [];

    if ($this->entityTypeManager->hasDefinition('combi_grp')) {
      $entityType = $this->entityTypeManager->getDefinition('combi_grp');
      $data += $this->viewsSchemaProvider->buildClosureViewsData($entityType);

      $data['combi_grp_field_data']['combi_grp_rollup_text'] = [
        'title' => new TranslatableMarkup('Rolled-up branch text'),
        'help' => new TranslatableMarkup('Combined text across this Combi Group item and all nested descendants.'),
        'field' => [
          'id' => 'combi_grp_views_rollup_text',
        ],
      ];

      $data['combi_grp_field_data']['combi_grp_hierarchy_indent'] = [
        'title' => new TranslatableMarkup('Hierarchy depth indicator'),
        'help' => new TranslatableMarkup('Visual indentation prefix based on the item\'s hierarchy level.'),
        'field' => [
          'id' => 'combi_grp_views_hierarchy_indent',
        ],
      ];
    }

    return $data;
  }

}
