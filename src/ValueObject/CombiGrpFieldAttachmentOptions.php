<?php

declare(strict_types=1);

namespace Drupal\combi_grp\ValueObject;

use Drupal\combi_grp\Enum\CombiGrpFieldRequirement;

/**
 *
 */
final readonly class CombiGrpFieldAttachmentOptions {

  /**
   * @param string $label
   *   Human-readable field label (defaults to the field machine name if empty).
   * @param string[] $subgroups
   *   Subgroup machine names where this field is active.
   * @param array<string, mixed> $storageSettings
   *   Field storage settings.
   * @param array<string, mixed> $fieldSettings
   *   Field instance settings.
   * @param int $cardinality
   *   Field cardinality (-1 = unlimited, 1 = single value).
   * @param \Drupal\combi_grp\Enum\CombiGrpFieldRequirement $requirement
   *   Whether the field instance is optional or required.
   */
  public function __construct(
    public string $label = '',
    public array $subgroups = ['root'],
    public array $storageSettings = [],
    public array $fieldSettings = [],
    public int $cardinality = 1,
    public CombiGrpFieldRequirement $requirement = CombiGrpFieldRequirement::Optional,
  ) {}

  /**
   *
   */
  public function isRequired(): bool {
    return $this->requirement === CombiGrpFieldRequirement::Required;
  }

}
