<?php

declare(strict_types=1);

namespace Drupal\combi_field\Service;

use Drupal\combi_field\CombiFieldTypeInterface;

/**
 * Defines the contract for building the Manage Fields table render array.
 */
interface CombiFieldManageFieldsTableBuilderInterface {

  /**
   * Builds the complete table render array for a CombiFieldType's subfields.
   */
  public function buildTable(CombiFieldTypeInterface $combiFieldType): array;

}
