<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Enum;

/**
 *
 */
enum CombiGrpFieldRequirement: string {

  case Optional = 'optional';
  case Required = 'required';

}
