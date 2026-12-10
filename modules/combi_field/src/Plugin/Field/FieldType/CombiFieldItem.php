<?php

declare(strict_types=1);

namespace Drupal\combi_field\Plugin\Field\FieldType;

use Drupal\combi_field\Plugin\Derivative\CombiFieldDeriver;
use Drupal\combi_grp\Plugin\Field\FieldType\CombiGrpFieldItemBase;
use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 *
 */
#[FieldType(
  id: 'combi_field',
  label: new TranslatableMarkup('Combi field'),
  description: new TranslatableMarkup('Hierarchical composite field stored using native Schema API columns.'),
  category: 'combi_field',
  default_widget: 'combi_field_default',
  default_formatter: 'combi_field_default',
  deriver: CombiFieldDeriver::class,
)]
final class CombiFieldItem extends CombiGrpFieldItemBase {

  /**
   *
   */
  protected static function resolveCombiGrpSubfieldDefinitions(FieldStorageDefinitionInterface $field_definition): array {
    $combiTypeId = str_replace('combi_field:', '', $field_definition->getType());
    return \Drupal::service('combi_field.manager')->getExpandedSubfields($combiTypeId);
  }

}
