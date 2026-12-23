<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Event;

use Drupal\combi_grp\ValueObject\CombiGrpTreeCoordinate;
use Symfony\Contracts\EventDispatcher\Event;

/**
 *
 */
final class CombiGrpItemRemovedEvent extends Event {

  public function __construct(
    public readonly CombiGrpTreeCoordinate $coordinate,
  ) {}

}
