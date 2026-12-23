<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Event;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 *
 */
final class CombiGrpItemSyncedEvent extends Event {

  public function __construct(
    public readonly CombiGrpItemInterface $item,
  ) {}

}
