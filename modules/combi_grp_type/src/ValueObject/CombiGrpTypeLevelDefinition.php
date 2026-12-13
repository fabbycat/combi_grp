<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\ValueObject;

/**
 *
 */
final readonly class CombiGrpTypeLevelDefinition {

  public function __construct(
    public int $level,
    public string $label,
    public int $cardinality = -1,
  ) {}

  /**
   *
   */
  public function toArray(): array {
    return [
      'level' => $this->level,
      'label' => $this->label,
      'cardinality' => $this->cardinality,
    ];
  }

  /**
   *
   */
  public static function fromArray(array $data): self {
    return new self(
      level: (int) ($data['level'] ?? 1),
      label: (string) ($data['label'] ?? 'Level 1'),
      cardinality: (int) ($data['cardinality'] ?? -1),
    );
  }

}
