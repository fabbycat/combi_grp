<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

use Drupal\combi_grp\ValueObject\CombiGrpRollupOptions;
use Drupal\Core\Entity\FieldableEntityInterface;

interface CombiGrpRollupExtractorInterface {

  /**
   * Extracts searchable/indexable text snippets across a root item and its descendants.
   *
   * @return string[]
   */
  public function extractBranchText(CombiGrpItemInterface $root, ?CombiGrpRollupOptions $options = NULL): array;

  /**
   * Flattens an entire branch into a single normalized string.
   */
  public function flattenBranchText(CombiGrpItemInterface $root, ?CombiGrpRollupOptions $options = NULL): string;

  /**
   * Extracts all CombiGrpItemInterface roots attached to a host entity (e.g. Node)
   * and flattens them across all combi_grp_ref fields.
   */
  public function flattenHostEntityText(FieldableEntityInterface $host, ?CombiGrpRollupOptions $options = NULL): string;

}
