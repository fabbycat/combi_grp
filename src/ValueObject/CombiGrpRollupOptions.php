<?php

declare(strict_types=1);

namespace Drupal\combi_grp\ValueObject;

use Drupal\combi_grp\Enum\CombiGrpPublicationFilter;

/**
 *
 */
final readonly class CombiGrpRollupOptions {

  /**
   * @param int $maxDepth
   *   Maximum traversal depth (0 = unlimited).
   * @param string[] $includeSubgroups
   *   Optional allow-list of subgroup machine names (empty = all subgroups).
   * @param string[] $excludeFields
   *   Optional deny-list of field machine names to skip during rollup.
   * @param \Drupal\combi_grp\Enum\CombiGrpPublicationFilter $publicationFilter
   *   Whether to include unpublished items during rollup extraction.
   */
  public function __construct(
    public int $maxDepth = 0,
    public array $includeSubgroups = [],
    public array $excludeFields = [],
    public CombiGrpPublicationFilter $publicationFilter = CombiGrpPublicationFilter::PublishedOnly,
  ) {}

  /**
   *
   */
  public function includesUnpublished(): bool {
    return $this->publicationFilter === CombiGrpPublicationFilter::IncludeUnpublished;
  }

}
