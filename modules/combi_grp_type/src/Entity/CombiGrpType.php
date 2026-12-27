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
  label: new TranslatableMarkup('Combi group'),
  label_collection: new TranslatableMarkup('Combi groups'),
  label_singular: new TranslatableMarkup('combi group'),
  label_plural: new TranslatableMarkup('combi groups'),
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
    'icon_media_id',
    'levels',
  ],
)]
final class CombiGrpType extends ConfigEntityBundleBase implements CombiGrpTypeInterface {

  protected string $id = '';

  protected string $label = '';

  protected string $description = '';

  protected ?int $icon_media_id = NULL;

  /**
   * @var array<string|int, array<string, mixed>>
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
   * Returns all hierarchy level definitions keyed by machine name.
   *
   * @return array<string, \Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition>
   */
  public function getLevels(): array {
    $definitions = [];
    foreach ($this->levels as $key => $raw) {
      $def = new CombiGrpTypeLevelDefinition(
        level: (int) ($raw['level'] ?? 0),
        label: (string) ($raw['label'] ?? ''),
        machineName: (string) ($raw['machine_name'] ?? ''),
        parentLevel: (int) ($raw['parent_level'] ?? 0),
        parentMachineName: (string) ($raw['parent_machine_name'] ?? ''),
        cardinality: (int) ($raw['cardinality'] ?? -1),
      );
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
    $depths = array_map(static fn(CombiGrpTypeLevelDefinition $definition): int => $definition->level, $levels);
    return max($depths);

  }

  /**
   *
   */
  public function getIconMediaId(): ?int {
    return $this->icon_media_id !== NULL ? (int) $this->icon_media_id : NULL;
  }

  /**
   *
   */
  public function setIconMediaId(?int $mediaId): static {
    $this->icon_media_id = ($mediaId !== NULL && $mediaId > 0) ? $mediaId : NULL;
    return $this;
  }

}
