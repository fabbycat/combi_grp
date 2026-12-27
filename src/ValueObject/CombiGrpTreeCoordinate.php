<?php

declare(strict_types=1);

namespace Drupal\combi_grp\ValueObject;

/**
 *
 */
final readonly class CombiGrpTreeCoordinate {

  public function __construct(
    public string $entityTypeId,
    public ?int $entityId,
    public ?int $revisionId,
    public ?int $parentId = NULL,
    public ?int $parentRevisionId = NULL,
    public int $level = 0,
    public string $subgroup = 'root',
    public int $weight = 0,
    public string $hostType = '',
    public string $hostId = '',
    public string $hostFieldName = '',
  ) {}

}
