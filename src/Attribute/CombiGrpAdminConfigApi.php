<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a CombiGrpSettingsSection attribute for extending settings pages.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class CombiGrpAdminConfigApi extends Plugin {

  public function __construct(
    public readonly string $id,
    public readonly string $target_form,
    public readonly TranslatableMarkup $title,
    public readonly ?TranslatableMarkup $description = NULL,
    public readonly int $weight = 0,
    public readonly ?string $deriver = NULL,
  ) {}

}
