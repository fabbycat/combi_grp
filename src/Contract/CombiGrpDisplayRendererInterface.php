<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

/**
 *
 */
interface CombiGrpDisplayRendererInterface {

  /**
   * Renders the specified active fields for a CombiGrpItemInterface using its view display.
   *
   * @param string[] $activeFieldNames
   *
   * @return array<string, mixed>
   */
  public function renderActiveFields(
    CombiGrpItemInterface $item,
    array $activeFieldNames,
    string $langcode,
    string $viewMode = 'default',
  ): array;

}
