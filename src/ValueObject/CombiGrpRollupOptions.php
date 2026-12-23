<?php

declare(strict_types=1);

namespace Drupal\combi_grp\ValueObject;

/**
 *
 */
final readonly class CombiGrpRollupOptions {

  /**
   * @param int|null $maxDepth
   *   Maximum relative depth to traverse (NULL = unlimited).
   * @param string[] $includeSubgroups
   *   Restrict extraction to specific subgroup machine names (empty = all).
   * @param string[] $excludeFields
   *   Field machine names to skip during extraction.
   * @param bool $includeUnpublished
   *   Whether unpublished items should be included.
   * @param string $separator
   *   Glue string used when flattening extracted text snippets.
   */
  public function __construct(
    public ?int $maxDepth = NULL,
    public array $includeSubgroups = [],
    public array $excludeFields = [],
    public bool $includeUnpublished = FALSE,
    public string $separator = ' ',
  ) {}

}
