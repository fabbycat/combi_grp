<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\Field\FieldType;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Plugin\Derivative\CombiGrpRefDeriver;
use Drupal\Core\Entity\RevisionableInterface;
use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;

/**
 *
 */
#[FieldType(
  id: 'combi_grp_ref',
  label: new TranslatableMarkup('Combi Group'),
  description: new TranslatableMarkup('Attaches a hierarchical Combi Group field tree to any entity or bundle.'),
  category: 'combi_grp',
  default_widget: 'combi_grp_nested_widget',
  default_formatter: 'combi_grp_nested_formatter',
  list_class: '\Drupal\Core\Field\EntityReferenceFieldItemList',
  no_ui: TRUE,
  deriver: CombiGrpRefDeriver::class,
)]
class CombiGrpRefItem extends EntityReferenceItem {

  /**
   *
   */
  public static function getPreconfiguredOptions(): array {
    return [];
  }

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
  public static function defaultStorageSettings(): array {
    return [
      'target_type' => 'combi_grp',
    ] + parent::defaultStorageSettings();
  }

  /**
   *
   */
  public static function defaultFieldSettings(): array {
    return [
      'handler' => 'default:combi_grp',
      'handler_settings' => [
        'target_bundles' => [],
      ],
    ] + parent::defaultFieldSettings();
  }

  /**
   *
   */
  public function storageSettingsForm(array &$form, FormStateInterface $form_state, $has_data): array {
    $element = parent::storageSettingsForm($form, $form_state, $has_data);

    // Lock target_type to 'combi_grp' and hide the selector from the UI.
    if (isset($element['target_type'])) {
      $element['target_type']['#type'] = 'value';
      $element['target_type']['#value'] = 'combi_grp';
      $element['target_type']['#default_value'] = 'combi_grp';
    }

    return $element;
  }

  /**
   *
   */
  public function fieldSettingsForm(array $form, FormStateInterface $form_state): array {
    $element = parent::fieldSettingsForm($form, $form_state);

    // Hide the generic Entity Reference handler & target_bundles checkboxes
    // since the selected derivative (combi_grp_ref:{bundle}) already locks the bundle.
    if (isset($element['handler'])) {
      $element['handler']['#access'] = FALSE;
    }

    return $element;
  }

  /**
   * @property int|null $target_revision_id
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

  /**
   *
   */
  public function postSave($update): bool {
    assert(is_bool($update));
    $host = $this->getEntity();
    $target = $this->entity;

    if ($target instanceof CombiGrpItemInterface && $host->id() !== NULL) {
      $hostType = $host->getEntityTypeId();
      $hostId = (string) $host->id();
      $fieldName = $this->getFieldDefinition()->getName();

      if ($target->getHostId() !== $hostId || $target->getHostType() !== $hostType) {
        $this->propagateHostContext($target, $hostType, $hostId, $fieldName);
      }
    }

    return FALSE;
  }

  /**
   *
   */
  private function propagateHostContext(CombiGrpItemInterface $item, string $hostType, string $hostId, string $fieldName): void {
    $item->setHostContext($hostType, $hostId, $fieldName);
    $item->save();

    foreach ($item->getChildren() as $child) {
      $this->propagateHostContext($child, $hostType, $hostId, $fieldName);
    }
  }

}
