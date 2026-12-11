<?php

declare(strict_types=1);

namespace Drupal\combi_field;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Provides an interface defining a CombiFieldType configuration entity.
 *
 * A CombiFieldType represents a reusable composite field schema stored in
 * Drupal's configuration system (e.g. 'combi_field.combi_field_type.hero').
 * Each entity holds an ordered tree of subfield definitions (leaf Drupal field
 * types, inline 'combi_group' wrappers, or references to other
 * 'combi_field:*' types) along with their widget and formatter settings.
 *
 * When saved, Drupal's CombiFieldItemDeriver exposes each CombiFieldType as a
 * selectable field type plugin ('combi_field:{id}') that can be attached to
 * host content entities such as nodes or blocks.
 *
 * @see \Drupal\combi_field\Entity\CombiFieldType
 * @see \Drupal\combi_field\Plugin\Derivative\CombiFieldItemDeriver
 * @see \Drupal\combi_field\CombiFieldManagerInterface
 */
interface CombiFieldTypeInterface extends ConfigEntityInterface {

  /**
   * Returns all subfield configurations defined on this Combi field.
   *
   * @return array
   *   An associative array of subfield definitions keyed by machine name.
   */
  public function getSubfields(): array;

  /**
   * Returns a single subfield configuration by machine name.
   *
   * @param string $name
   *   The machine name of the subfield.
   *
   * @return array|null
   *   The subfield configuration array, or NULL if it does not exist.
   */
  public function getSubfield(string $name): ?array;

  /**
   * Sets or updates a subfield configuration on this Combi field.
   *
   * @param string $name
   *   The machine name of the subfield.
   * @param array $definition
   *   The normalized subfield configuration array.
   *
   * @return static
   *   The called CombiFieldType entity instance.
   */
  public function setSubfield(string $name, array $definition): static;

  /**
   * Removes a subfield configuration from this Combi field.
   *
   * @param string $name
   *   The machine name of the subfield to remove.
   *
   * @return static
   *   The called CombiFieldType entity instance.
   */
  public function removeSubfield(string $name): static;

}
