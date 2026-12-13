<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Event;

use Symfony\Contracts\EventDispatcher\Event;

/**
 *
 */
final class CombiGrpTypeLevelFieldsAlterEvent extends Event {

  /**
   * @param string[] $fieldNames
   */
  public function __construct(
    public readonly string $bundle,
    public readonly int $level,
    public array $fieldNames,
  ) {}

}
