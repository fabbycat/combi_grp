<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Field;

use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Field\TypedData\FieldItemDataDefinition;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\TypedData\OptionsProviderInterface;

/**
 * Provides an in-memory field definition for composite subfields.
 *
 * Overrides getOptionsProvider() so options widgets (such as select lists and
 * checkboxes) resolve allowed values from the subfield's own FieldItemList
 * rather than looking up the subfield name on the host entity.
 *
 * This was due to failures with subfield option widgets resolving incorrectly
 * or not at all.
 */
class CombiGrpSubfieldDefinition extends BaseFieldDefinition {

  /**
   * The hydrated in-memory field item list for this subfield.
   *
   * @var \Drupal\Core\Field\FieldItemListInterface|null
   */
  protected ?FieldItemListInterface $subfieldItemList = NULL;

  /**
   * Attaches the hydrated subfield item list to this definition.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface $items
   *   The hydrated subfield item list.
   *
   * @return $this
   */
  public function setSubfieldItemList(FieldItemListInterface $items): static {
    $this->subfieldItemList = $items;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function setSetting($setting_name, $value): static {
    parent::setSetting($setting_name, $value);
    if ($this->itemDefinition instanceof FieldItemDataDefinition) {
      $this->itemDefinition->setSetting($setting_name, $value);
    }
    $this->propertyDefinitions = NULL;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getOptionsProvider($property_name, FieldableEntityInterface $entity): ?OptionsProviderInterface {
    if ($this->subfieldItemList !== NULL) {
      $item = $this->subfieldItemList->first();
      if ($item === NULL) {
        $clonedList = clone $this->subfieldItemList;
        $item = $clonedList->appendItem();
      }
      if ($item instanceof OptionsProviderInterface) {
        return $item;
      }
      if ($this->subfieldItemList instanceof OptionsProviderInterface) {
        return $this->subfieldItemList;
      }
    }

    // Fallback when called before setSubfieldItemList() (such as formatters):
    // instantiate a temporary field item list bound to this definition.
    $itemList = \Drupal::typedDataManager()->create($this, [], $this->getName(), $entity->getTypedData());
    if ($itemList instanceof FieldItemListInterface) {
      $item = $itemList->appendItem();
      if ($item instanceof OptionsProviderInterface) {
        return $item;
      }
    }

    return parent::getOptionsProvider($property_name, $entity);
  }

}
