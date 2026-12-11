<?php

declare(strict_types=1);

namespace Drupal\combi_field\Service;

use Drupal\combi_field\Plugin\Field\FieldType\CombiFieldItem;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Field\FieldException;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field\FieldStorageConfigInterface;

/**
 * Attaches Combi field types to host entity bundles and configures displays.
 *
 * This service encapsulates the full bundle-attachment lifecycle when a
 * reusable CombiFieldType is added to a host content entity (such as a node
 * content type or block type):
 * 1. Verifies that the target entity type and bundle are enabled in
 *    'combi_field.settings:allowed_entity_bundles'.
 * 2. Creates the FieldStorageConfig entity (forcing unlimited -1 cardinality
 *    for multi-row hierarchical tree storage) after validating that every
 *    generated SQL column fits within MySQL/MariaDB's 64-character identifier
 *    limit.
 * 3. Creates the bundle-specific FieldConfig instance if not already present.
 * 4. Enables the 'combi_field_default' widget and formatter on the bundle's
 *    default form and view displays.
 *
 * @see \Drupal\combi_field\Service\CombiFieldBundleAttacherInterface
 * @see \Drupal\combi_field\CombiFieldManager::attachToBundle()
 */
final class CombiFieldBundleAttacher implements CombiFieldBundleAttacherInterface {

  /**
   * Constructs a CombiFieldBundleAttacher service.
   *
   * @param \Drupal\combi_field\Service\CombiFieldDiscoveryInterface $discovery
   *   The discovery service used to verify that the target host entity type
   *   and bundle are permitted to attach Combi fields.
   * @param \Drupal\Core\Entity\EntityDisplayRepositoryInterface $entityDisplayRepository
   *   The entity display repository used to load and save the default form
   *   and view displays for the target bundle.
   */
  public function __construct(
    protected CombiFieldDiscoveryInterface $discovery,
    protected EntityDisplayRepositoryInterface $entityDisplayRepository,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function attachToBundle(string $combiTypeId, string $entityTypeId, string $bundle, string $fieldName, string $label, int $cardinality = -1): void {
    $allowed = $this->discovery->isBundleAllowed($entityTypeId, $bundle);
    if (!$allowed) {
      throw new \InvalidArgumentException(sprintf(
        'Entity type "%s" bundle "%s" is not enabled in Combi Fields settings.',
        $entityTypeId,
        $bundle
      ));
    }

    $this->ensureFieldStorage($entityTypeId, $fieldName, 'combi_field:' . $combiTypeId);
    $this->ensureFieldInstance($entityTypeId, $bundle, $fieldName, $label);
    $this->configureDisplays($entityTypeId, $bundle, $fieldName);
  }

  /**
   * Creates the FieldStorageConfig entity if it does not already exist.
   *
   * Forces cardinality to -1 because Combi fields store every node in the
   * hierarchical tree (root items, repeating subgroups, and leaf values) as
   * individual rows in the field's dedicated SQL table.
   *
   * @param string $entityTypeId
   *   The host entity type ID.
   * @param string $fieldName
   *   The host field machine name.
   * @param string $derivativeType
   *   The full derivative field type plugin ID ('combi_field:{combiTypeId}').
   *
   * @throws \Drupal\Core\Field\FieldException
   *   Thrown if schema validation detects an overlong SQL column identifier.
   */
  protected function ensureFieldStorage(string $entityTypeId, string $fieldName, string $derivativeType): void {
    if (FieldStorageConfig::loadByName($entityTypeId, $fieldName)) {
      return;
    }

    $fieldStorage = FieldStorageConfig::create([
      'field_name' => $fieldName,
      'entity_type' => $entityTypeId,
      'type' => $derivativeType,
      'cardinality' => -1,
    ]);

    $this->validateColumnLengths($fieldStorage, $fieldName);
    $fieldStorage->save();
  }

  /**
   * Verifies that every generated SQL column fits within 64 characters.
   *
   * MySQL and MariaDB reject CREATE TABLE statements when any column name
   * exceeds 64 characters. Validating '{field_name}_{column_suffix}' before
   * saving FieldStorageConfig produces a clean FieldException instead of a
   * low-level SQL syntax error.
   *
   * @param \Drupal\field\FieldStorageConfigInterface $fieldStorage
   *   The unsaved FieldStorageConfig entity whose schema will be inspected.
   * @param string $fieldName
   *   The host field machine name prefix.
   *
   * @throws \Drupal\Core\Field\FieldException
   *   Thrown when any column name exceeds 64 characters.
   */
  protected function validateColumnLengths(FieldStorageConfigInterface $fieldStorage, string $fieldName): void {
    $schema = CombiFieldItem::schema($fieldStorage);
    foreach (array_keys($schema['columns'] ?? []) as $columnSuffix) {
      $fullColumnName = $fieldName . '_' . $columnSuffix;
      if (strlen($fullColumnName) > 64) {
        throw new FieldException(sprintf(
          'SQL column "%s" (%d characters) exceeds MySQL\'s 64-character identifier limit. Use a shorter field machine name or shorter subfield names.',
          $fullColumnName,
          strlen($fullColumnName)
        ));
      }
    }
  }

  /**
   * Creates the bundle-specific FieldConfig instance if not already present.
   *
   * @param string $entityTypeId
   *   The host entity type ID.
   * @param string $bundle
   *   The host bundle machine name.
   * @param string $fieldName
   *   The host field machine name.
   * @param string $label
   *   The human-readable label for the field instance on this bundle.
   */
  protected function ensureFieldInstance(string $entityTypeId, string $bundle, string $fieldName, string $label): void {
    if (FieldConfig::loadByName($entityTypeId, $bundle, $fieldName)) {
      return;
    }

    FieldConfig::create([
      'field_name' => $fieldName,
      'entity_type' => $entityTypeId,
      'bundle' => $bundle,
      'label' => $label,
    ])->save();
  }

  /**
   * Enables 'combi_field_default' on the bundle's default form/view displays.
   *
   * @param string $entityTypeId
   *   The host entity type ID.
   * @param string $bundle
   *   The host bundle machine name.
   * @param string $fieldName
   *   The host field machine name to add to the displays.
   */
  protected function configureDisplays(string $entityTypeId, string $bundle, string $fieldName): void {
    $this->entityDisplayRepository->getFormDisplay($entityTypeId, $bundle)
      ->setComponent($fieldName, ['type' => 'combi_field_default'])
      ->save();

    $this->entityDisplayRepository->getViewDisplay($entityTypeId, $bundle)
      ->setComponent($fieldName, ['type' => 'combi_field_default'])
      ->save();
  }

}
