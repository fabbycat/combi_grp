<?php

declare(strict_types=1);

namespace Drupal\combi_grp\ValueObject;

use Drupal\combi_grp\Enum\CombiGrpPublicationFilter;

/**
 *
 */
final readonly class CombiGrpRollupOptions {

  public function __construct(
    public int $maxDepth = 0,
    public array $includeSubgroups = [],
    public array $excludeFields = [],
    public string $separator = ' ',
    public CombiGrpPublicationFilter $publicationFilter = CombiGrpPublicationFilter::PublishedOnly,
  ) {}

  /**
   *
   */
  public function includesUnpublished(): bool {
    return $this->publicationFilter === CombiGrpPublicationFilter::IncludeUnpublished;
  }

}
