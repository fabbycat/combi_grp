<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\ValueObject;

use Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition;

/**
 *
 */
final readonly class CombiGrpTypeLevelDefinition extends CombiGrpLevelDefinition {

  public function __construct(
    public int $level,
    public string $label,
    public string $machineName = '',
    public ?int $parentLevel = NULL,
    public string $parentMachineName = '',
    public int $cardinality = -1,
  ) {}

  /**
   *
   */
  public function toArray(): array {
    return [
      'level' => $this->level,
      'label' => $this->label,
      'machine_name' => $this->machineName,
      'parent_level' => $this->parentLevel,
      'parent_machine_name' => $this->parentMachineName,
      'cardinality' => $this->cardinality,
    ];
  }

  /**
   *
   */
  public static function fromArray(array $data): self {
    $level = (int) ($data['level'] ?? 0);
    $defaultParent = $level > 0 ? $level - 1 : NULL;

    return new self(
    level: $level,
    label: (string) ($data['label'] ?? "Level $level"),
    machineName: (string) ($data['machine_name'] ?? "level_$level"),
    parentLevel: array_key_exists('parent_level', $data) && $data['parent_level'] !== NULL
      ? (int) $data['parent_level']
      : $defaultParent,
    parentMachineName: (string) ($data['parent_machine_name'] ?? ''),
    cardinality: (int) ($data['cardinality'] ?? -1),
    );
  }

}
