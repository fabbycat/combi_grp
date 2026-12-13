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
  label: new TranslatableMarkup('Combi Group Type'),
  label_collection: new TranslatableMarkup('Combi Group Types'),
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
    foreach ($this->levels as $raw) {
      $def = CombiGrpTypeLevelDefinition::fromArray($raw);
      $definitions[$def->level] = $def;
    }
    ksort($definitions);
    return $definitions;
  }

  /**
   *
   */
  public function getLevelDefinition(int $level): ?CombiGrpTypeLevelDefinition {
    return $this->getLevels()[$level] ?? NULL;
  }

  /**
   *
   */
  public function setLevels(array $levels): static {
    $this->levels = [];
    foreach ($levels as $levelDef) {
      $this->levels[$levelDef->level] = $levelDef->toArray();
    }
    ksort($this->levels);
    return $this;
  }

  /**
   *
   */
  public function getMaxLevel(): int {
    $levels = $this->getLevels();
    return $levels === [] ? 0 : max(array_keys($levels));
  }

}
