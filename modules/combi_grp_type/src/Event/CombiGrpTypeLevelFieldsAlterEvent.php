<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Event;

use Drupal\Component\EventDispatcher\Event;

/**
 *
 */
class CombiGrpTypeLevelFieldsAlterEvent extends Event {

  /**
   * @param string[] $fieldNames
   */
  public function __construct(
    public readonly string $bundleId,
    public readonly int $level,
    public array $fieldNames,
  ) {}

  /**
   *
   */
  public function getBundleId(): string {
    return $this->bundleId;
  }

  /**
   *
   */
  public function getLevel(): int {
    return $this->level;
  }

}
