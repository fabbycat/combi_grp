<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Trait;

use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;

/**
 *
 */
trait CombiGrpConfigTrait {

  protected ?CombiGrpSettingsInterface $combiGrpSettings = NULL;

  /**
   * @SuppressWarnings(PHPMD.StaticAccess)
   */
  protected function combiGrpSettings(): CombiGrpSettingsInterface {
    if ($this->combiGrpSettings === NULL) {
      $this->combiGrpSettings = \Drupal::service(CombiGrpSettingsInterface::class);
    }
    return $this->combiGrpSettings;
  }

}
