<?php

declare(strict_types=1);

namespace Drupal\combi_field\Entity;

use Drupal\combi_field\CombiFieldTypeInterface;
use Drupal\combi_field\CombiFieldTypeListBuilder;
use Drupal\combi_field\Form\CombiFieldTypeForm;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines the CombiFieldType configuration entity.
 */
#[ConfigEntityType(
  id: 'combi_field_type',
  label: new TranslatableMarkup('Combi field'),
  label_collection: new TranslatableMarkup('Combi fields'),
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
  ],
  handlers: [
    'list_builder' => CombiFieldTypeListBuilder::class,
    'form' => [
      'add' => CombiFieldTypeForm::class,
      'edit' => CombiFieldTypeForm::class,
      'delete' => EntityDeleteForm::class,
    ],
  ],

  links: [
    'collection' => '/admin/structure/combi_field',
    'add-form' => '/admin/structure/combi_field/add',
    'edit-form' => '/admin/structure/combi_field/manage/{combi_field_type}',
    'delete-form' => '/admin/structure/combi_field/manage/{combi_field_type}/delete',
  ],

  admin_permission: 'administer combi_field',
  config_export: [
    'id',
    'label',
    'description',
    'subfields',
  ],
)]
final class CombiFieldType extends ConfigEntityBase implements CombiFieldTypeInterface {

  /**
   * The Combi field machine name ID.
   *
   * @var string
   */
  protected string $id;

  /**
   * The human-readable label of the Combi field.
   *
   * @var string
   */
  protected string $label = '';

  /**
   * The administrative description of the Combi field.
   *
   * @var string
   */
  protected string $description = '';

  /**
   * The configured subfields keyed by machine name.
   *
   * @var array
   */
  protected array $subfields = [];

  /**
   * {@inheritdoc}
   */
  public function getSubfields(): array {
    return $this->subfields;
  }

  /**
   * {@inheritdoc}
   */
  public function getSubfield(string $name): ?array {
    return $this->subfields[$name] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function setSubfield(string $name, array $definition): self {
    $this->subfields[$name] = $definition + ['name' => $name];
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function removeSubfield(string $name): self {
    unset($this->subfields[$name]);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(EntityStorageInterface $storage, $update = TRUE): void {
    parent::postSave($storage, $update);
    \Drupal::service('plugin.manager.field.field_type')->clearCachedDefinitions();
    \Drupal::typedDataManager()->clearCachedDefinitions();
    \Drupal::service('combi_grp.tree_manager')->syncAttachedFieldStorage('combi_field:' . $this->id());
  }

}
