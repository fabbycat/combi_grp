<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Entity;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Field\CombiGrpTreeComputedItemList;
use Drupal\combi_grp\Trait\CombiGrpItemTrait;
use Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface;
use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\EditorialContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\user\EntityOwnerTrait;

/**
 *
 */
#[ContentEntityType(
  id: 'combi_grp',
  label: new TranslatableMarkup('Combi group item'),
  label_collection: new TranslatableMarkup('Combi group items'),
  label_singular: new TranslatableMarkup('combi group item'),
  label_plural: new TranslatableMarkup('combi group items'),
  handlers: [
    'access' => \Drupal\combi_grp_type\Access\CombiGrpTypeAccessControlHandler::class,
    'storage' => \Drupal\Core\Entity\Sql\SqlContentEntityStorage::class,
    'views_data' => \Drupal\views\EntityViewsData::class,
  ],
  entity_keys: [
    'id' => 'id',
    'revision' => 'vid',
    'bundle' => 'type',
    'uuid' => 'uuid',
    'langcode' => 'langcode',
    'owner' => 'uid',
    'published' => 'status',
  ],
  revision_metadata_keys: [
    'revision_user' => 'revision_uid',
    'revision_created' => 'revision_timestamp',
    'revision_log_message' => 'revision_log',
  ],
  bundle_entity_type: 'combi_grp_type',
  field_ui_base_route: 'entity.combi_grp_type.edit_form',
  base_table: 'combi_grp',
  data_table: 'combi_grp_field_data',
  revision_table: 'combi_grp_revision',
  revision_data_table: 'combi_grp_field_revision',
  translatable: TRUE,
  show_revision_ui: TRUE,
)]
final class CombiGrpTypeItem extends EditorialContentEntityBase implements CombiGrpTypeEntityInterface {

  use CombiGrpItemTrait;
  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   *
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    if (isset($fields['revision_log_message']) && $fields['revision_log_message'] instanceof BaseFieldDefinition) {
      $fields['revision_log_message']
        ->setDisplayOptions('form', ['region' => 'hidden'])
        ->setDisplayConfigurable('form', FALSE);
    }

    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['host_type'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Host entity type'))
      ->setSetting('max_length', 32)
      ->setSetting('is_ascii', TRUE)
      ->setRevisionable(TRUE)
      ->setTranslatable(FALSE);

    $fields['host_id'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Host entity ID'))
      ->setSetting('max_length', 64)
      ->setSetting('is_ascii', TRUE)
      ->setRevisionable(TRUE)
      ->setTranslatable(FALSE);

    $fields['host_field_name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Host field name'))
      ->setSetting('max_length', 32)
      ->setSetting('is_ascii', TRUE)
      ->setRevisionable(TRUE)
      ->setTranslatable(FALSE);

    $fields['parent_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Parent item'))
      ->setSetting('target_type', 'combi_grp')
      ->setRevisionable(TRUE)
      ->setTranslatable(FALSE);

    $fields['parent_vid'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Parent revision ID'))
      ->setSetting('unsigned', TRUE)
      ->setRevisionable(TRUE)
      ->setTranslatable(FALSE);

    $fields['level'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Hierarchy level'))
      ->setDefaultValue(0)
      ->setSetting('unsigned', TRUE)
      ->setRevisionable(TRUE)
      ->setTranslatable(FALSE);

    $fields['subgroup'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Subgroup machine name'))
      ->setDefaultValue('root')
      ->setSetting('max_length', 32)
      ->setSetting('is_ascii', TRUE)
      ->setRevisionable(TRUE)
      ->setTranslatable(FALSE);

    $fields['weight'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Weight'))
      ->setDefaultValue(0)
      ->setRevisionable(TRUE)
      ->setTranslatable(FALSE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'))
      ->setRevisionable(TRUE)
      ->setTranslatable(TRUE);

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'))
      ->setRevisionable(TRUE)
      ->setTranslatable(TRUE);

    foreach (['ancestors', 'parent', 'children', 'siblings', 'descendants'] as $relation) {
      $fields[$relation] = BaseFieldDefinition::create('entity_reference')
        ->setLabel(new TranslatableMarkup('Tree @relation', ['@relation' => $relation]))
        ->setSetting('target_type', 'combi_grp')
        ->setSetting('tree_relation', $relation)
        ->setComputed(TRUE)
        ->setClass(CombiGrpTreeComputedItemList::class);
    }

    return $fields;
  }

  /**
   *
   */
  public function getSubgroup(): string {
    return (string) ($this->get('subgroup')->value ?? 'root');
  }

  /**
   *
   */
  public function setSubgroup(string $subgroup): static {
    $this->set('subgroup', $subgroup !== '' ? $subgroup : 'root');
    return $this;
  }

  /**
   *
   */
  public function getParentRevisionId(): ?int {
    $val = $this->get('parent_vid')->value;
    return $val !== NULL ? (int) $val : NULL;
  }

  /**
   *
   */
  public function setParentItem(?CombiGrpItemInterface $parent): static {
    if ($parent === NULL) {
      $this->set('parent_id', NULL);
      $this->set('parent_vid', NULL);
    }
    else {
      $this->set('parent_id', $parent->id());
      $this->set('parent_vid', $parent->getTreeRevisionId());
      $this->setHostContext($parent->getHostType(), $parent->getHostId(), $parent->getHostFieldName());
    }
    return $this;
  }

  /**
   *
   */
  public function getLevel(): int {
    return (int) ($this->get('level')->value ?? 0);
  }

  /**
   *
   */
  public function setLevel(int $level): static {
    $this->set('level', max(0, $level));
    return $this;
  }

  /**
   *
   */
  public function getWeight(): int {
    return (int) ($this->get('weight')->value ?? 0);
  }

  /**
   *
   */
  public function setWeight(int $weight): static {
    $this->set('weight', $weight);
    return $this;
  }

  /**
   *
   */
  public function getHostType(): string {
    return (string) ($this->get('host_type')->value ?? '');
  }

  /**
   *
   */
  public function getHostId(): string {
    return (string) ($this->get('host_id')->value ?? '');
  }

  /**
   *
   */
  public function getHostFieldName(): string {
    return (string) ($this->get('host_field_name')->value ?? '');
  }

  /**
   *
   */
  public function setHostContext(string $hostType, string $hostId, string $hostFieldName): static {
    $this->set('host_type', $hostType);
    $this->set('host_id', $hostId);
    $this->set('host_field_name', $hostFieldName);
    return $this;
  }

  /**
   *
   */
  public static function preDelete(EntityStorageInterface $storage, array $entities): void {
    parent::preDelete($storage, $entities);

    /** @var \Drupal\combi_grp\Contract\CombiGrpTreeManagerInterface $treeManager */
    $treeManager = \Drupal::service('combi_grp.tree_manager');
    $descendantsToDelete = [];

    foreach ($entities as $entity) {
      if ($entity instanceof CombiGrpItemInterface) {
        foreach ($treeManager->getDescendants($entity) as $descendant) {
          $descendantsToDelete[$descendant->id()] = $descendant;
        }
      }
    }

    if ($descendantsToDelete !== []) {
      $storage->delete(array_values($descendantsToDelete));
    }
  }

}
