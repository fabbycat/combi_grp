<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Entity;

use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition;
use Drupal\Core\Config\Entity\ConfigEntityBundleBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 *
 */
#[ConfigEntityType(
  id: 'combi_grp_type',
  label: new TranslatableMarkup('Combi group type'),
  label_collection: new TranslatableMarkup('Combi group types'),
  label_singular: new TranslatableMarkup('combi group type'),
  label_plural: new TranslatableMarkup('combi group types'),
  config_prefix: 'combi_grp_type',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'uuid' => 'uuid',
  ],
  bundle_of: 'combi_grp',
  config_export: [
    'id',
    'label',
    'description',
    'levels',
  ],
)]
final class CombiGrpType extends ConfigEntityBundleBase implements CombiGrpTypeInterface {

  protected string $id = '';

  protected string $label = '';

  protected string $description = '';

  /**
   * @var array<int, array{level: int, label: string, cardinality: int}>
   */
  protected array $levels = [];

  /**
   *
   */
  public function getDescription(): string {
    return $this->description;
  }

  /**
   *
   */
  public function setDescription(string $description): static {
    $this->description = $description;
    return $this;
  }

  /**
   *
   */
  public function getLevels(): array {
    $definitions = [];
    foreach ($this->levels as $key => $raw) {
      $def = CombiGrpTypeLevelDefinition::fromArray($raw);
      $mapKey = $def->machineName !== '' ? $def->machineName : (string) $key;
      $definitions[$mapKey] = $def;
    }
    return $definitions;
  }

  /**
   *
   */
  public function getLevelDefinition(int $level): ?CombiGrpTypeLevelDefinition {
    foreach ($this->getLevels() as $def) {
      if ($def->level === $level) {
        return $def;
      }
    }
    return NULL;
  }

  /**
   *
   */
  public function setLevels(array $levels): static {
    $this->levels = [];
    foreach ($levels as $levelDef) {
      $key = $levelDef->machineName !== '' ? $levelDef->machineName : (string) $levelDef->level;
      $this->levels[$key] = $levelDef->toArray();
    }
    return $this;
  }

  /**
   *
   */
  public function getMaxLevel(): int {
    $levels = $this->getLevels();
    if ($levels === []) {
      return 0;
    }
    $depths = array_map(static fn(CombiGrpTypeLevelDefinition $d): int => $d->level, $levels);
    return max($depths);
  }

}
