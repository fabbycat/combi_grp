<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

use Drupal\Core\Entity\EntityTypeInterface;

interface CombiGrpViewsSchemaProviderInterface {

  /**
   * Builds Views data definitions for the combi_grp_tree closure table
   * joined against a CombiGrpItemInterface content entity type.
   *
   * @return array<string, mixed>
   */
  public function buildClosureViewsData(EntityTypeInterface $entityType): array;

}
