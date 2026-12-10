<?php

declare(strict_types=1);

namespace Drupal\combi_field;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Provides an interface defining a CombiFieldType configuration entity.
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
   * @return $this
   */
  public function setSubfield(string $name, array $definition): self;

  /**
   * Removes a subfield configuration from this Combi field.
   *
   * @param string $name
   *   The machine name of the subfield to remove.
   *
   * @return $this
   */
  public function removeSubfield(string $name): self;

}
