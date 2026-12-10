<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\Field\FieldType;

use Drupal\Core\Field\FieldItemBase;
use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 *
 */
abstract class CombiGrpFieldItemBase extends FieldItemBase {

  /**
   * Resolves normalized subfield definitions (with nested_subfields expanded) for a storage definition.
   */
  abstract protected static function resolveCombiGrpSubfieldDefinitions(FieldStorageDefinitionInterface $field_definition): array;

  /**
   *
   */
  public static function schema(FieldStorageDefinitionInterface $field_definition): array {
    $subfields = static::resolveCombiGrpSubfieldDefinitions($field_definition);
    return \Drupal::service('combi_grp.tree_manager')->buildDynamicSchema($subfields);
  }

  /**
   *
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition): array {
    $subfields = static::resolveCombiGrpSubfieldDefinitions($field_definition);
    return \Drupal::service('combi_grp.tree_manager')->buildDynamicProperties($subfields);
  }

  /**
   *
   */
  public function isEmpty(): bool {
    return empty($this->get('item_id')->getValue());
  }

}
