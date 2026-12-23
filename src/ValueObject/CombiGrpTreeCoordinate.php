<?php

declare(strict_types=1);

namespace Drupal\combi_grp\ValueObject;

/**
 *
 */
final readonly class CombiGrpTreeCoordinate {

  public function __construct(
    public string $entityTypeId,
    public int $entityId,
    public int $revisionId,
    public ?int $parentRevisionId,
    public int $level,
    public int $weight,
    public string $hostType,
    public string $hostId,
    public string $hostFieldName = '',
  ) {}

}
