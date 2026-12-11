<?php

declare(strict_types=1);

namespace Drupal\combi_field\Service;

/**
 * Defines the contract for attaching Combi fields to host entity bundles.
 *
 * Orchestrates creating the FieldStorageConfig (after validating SQL column
 * identifier lengths), creating the bundle-level FieldConfig instance, and
 * enabling the 'combi_field_default' widget and formatter on displays.
 */
interface CombiFieldBundleAttacherInterface {

  /**
   * Attaches a CombiFieldType to a target host entity type and bundle.
   *
   * @param string $combiTypeId
   *   The machine name of the CombiFieldType to attach (e.g. 'hero_section').
   * @param string $entityTypeId
   *   The target host entity type ID (e.g. 'node', 'entity_test').
   * @param string $bundle
   *   The target bundle machine name (e.g. 'article').
   * @param string $fieldName
   *   The Drupal field machine name to create on the host entity (e.g.
   *   'field_hero').
   * @param string $label
   *   The human-readable field label shown on entity forms and displays.
   * @param int $cardinality
   *   (optional) Requested cardinality; note that Combi fields always store
   *   hierarchical rows using unlimited (-1) storage cardinality.
   *
   * @throws \InvalidArgumentException
   *   Thrown if the target entity type and bundle are not allowed in settings.
   * @throws \Drupal\Core\Field\FieldException
   *   Thrown if any generated SQL column name exceeds MySQL/MariaDB's
   *   64-character identifier limit.
   */
  public function attachToBundle(string $combiTypeId, string $entityTypeId, string $bundle, string $fieldName, string $label, int $cardinality = -1): void;

}
