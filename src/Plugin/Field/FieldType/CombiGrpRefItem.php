<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\Field\FieldType;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\Core\Entity\RevisionableInterface;
use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;

/**
 *
 */
#[FieldType(
  id: 'combi_grp_ref',
  label: new TranslatableMarkup('Combi Group Reference'),
  description: new TranslatableMarkup('Attaches a hierarchical Combi Group tree to any host entity.'),
  category: 'reference',
  default_widget: 'entity_reference_autocomplete',
  default_formatter: 'entity_reference_entity_view',
  list_class: '\Drupal\Core\Field\EntityReferenceFieldItemList',
)]
class CombiGrpRefItem extends EntityReferenceItem {

  /**
   *
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition): array {

    $properties = parent::propertyDefinitions($field_definition);
    $properties['target_revision_id'] = DataDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Target revision ID'))
      ->setSetting('unsigned', TRUE);

    return $properties;
  }

  /**
   *
   */
  public static function schema(FieldStorageDefinitionInterface $field_definition): array {
    $schema = parent::schema($field_definition);
    $schema['columns']['target_revision_id'] = [
      'type' => 'int',
      'unsigned' => TRUE,
    ];
    $schema['indexes']['target_revision_id'] = ['target_revision_id'];

    return $schema;
  }

  /**
   *
   */
  public function preSave(): void {
    parent::preSave();

    $host = $this->getEntity();
    $target = $this->entity;

    if ($target instanceof CombiGrpItemInterface && $host->id() !== NULL) {
      $target->setHostContext(
        hostType: $host->getEntityTypeId(),
        hostId: (string) $host->id(),
        hostFieldName: $this->getFieldDefinition()->getName(),
      );

      $hostIsNewRevision = $host instanceof RevisionableInterface && $host->isNewRevision();
      if ($target->isNew() || $hostIsNewRevision) {
        $target->setNewRevision(TRUE);
      }

      $target->save();
      $this->target_id = $target->id();
      $this->target_revision_id = $target->getTreeRevisionId();
    }
  }

}
