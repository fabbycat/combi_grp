<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Entity;

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 *
 */
trait CombiGrpTreeBaseFieldsTrait {

  /**
   * Builds the standard hierarchy and host-tracking base fields for Combi Group items.
   *
   * @return array<string, \Drupal\Core\Field\BaseFieldDefinition>
   */
  protected static function buildCombiGrpTreeBaseFields(): array {
    return [
      ...self::buildHostTrackingFields(),
      ...self::buildHierarchyPositionFields(),
    ];
  }

  /**
   * @return array<string, \Drupal\Core\Field\BaseFieldDefinition>
   */
  private static function buildHostTrackingFields(): array {
    return [
      'host_type' => BaseFieldDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Host entity type'))
        ->setSetting('max_length', 64)
        ->setRevisionable(TRUE),
      'host_id' => BaseFieldDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Host entity ID'))
        ->setSetting('max_length', 128)
        ->setRevisionable(TRUE),
      'host_field_name' => BaseFieldDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Host field name'))
        ->setSetting('max_length', 64)
        ->setRevisionable(TRUE),
    ];
  }

  /**
   * @return array<string, \Drupal\Core\Field\BaseFieldDefinition>
   */
  private static function buildHierarchyPositionFields(): array {
    return [
      'parent_id' => BaseFieldDefinition::create('integer')
        ->setLabel(new TranslatableMarkup('Parent item ID'))
        ->setSetting('unsigned', TRUE)
        ->setRevisionable(TRUE),
      'parent_vid' => BaseFieldDefinition::create('integer')
        ->setLabel(new TranslatableMarkup('Parent revision ID'))
        ->setSetting('unsigned', TRUE)
        ->setRevisionable(TRUE),
      'level' => BaseFieldDefinition::create('integer')
        ->setLabel(new TranslatableMarkup('Hierarchy level'))
        ->setDefaultValue(0)
        ->setRevisionable(TRUE),
      'subgroup' => BaseFieldDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Subgroup machine name'))
        ->setSetting('max_length', 64)
        ->setDefaultValue('root')
        ->setRevisionable(TRUE),
      'weight' => BaseFieldDefinition::create('integer')
        ->setLabel(new TranslatableMarkup('Weight'))
        ->setDefaultValue(0)
        ->setRevisionable(TRUE),
    ];
  }

}
