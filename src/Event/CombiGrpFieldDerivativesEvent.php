<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Event;

use Symfony\Contracts\EventDispatcher\Event;

final class CombiGrpFieldDerivativesEvent extends Event {

  /**
   * @param array<string, mixed> $basePluginDefinition
   * @param array<string, array<string, mixed>> $derivatives
   */
  public function __construct(
    public readonly array $basePluginDefinition,
    public array $derivatives = [],
  ) {}

}
