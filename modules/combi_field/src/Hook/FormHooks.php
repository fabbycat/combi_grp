<?php

declare(strict_types=1);

namespace Drupal\combi_field\Hook;

use Drupal\combi_field\CombiFieldManagerInterface;
use Drupal\Core\Field\FieldException;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\field\FieldStorageConfigInterface;

/**
 * Form and entity hooks for Combi Fields.
 */
final class FormHooks {

  public function __construct(
    protected CombiFieldManagerInterface $combiFieldManager,
    protected FieldTypePluginManagerInterface $fieldTypeManager,
  ) {}

  /**
     * Validates SQL column lengths and forces unlimited row cardinality.
     */
  #[Hook('field_storage_config_presave')]
  public function enforceRowStorageCardinality(FieldStorageConfigInterface $fieldStorage): void {
    $type = $fieldStorage->getType();
    if (!str_starts_with($type, 'combi_field:')) {
      return;
    }

    $schema = \Drupal\combi_field\Plugin\Field\FieldType\CombiFieldItem::schema($fieldStorage);
    $fieldName = $fieldStorage->getName();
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

    $fieldStorage->setCardinality(-1);
  }

  /**
   * Hides Combi field options in Field UI for disallowed entity bundles.
   */
  #[Hook('form_field_ui_field_storage_add_form_alter')]
  public function alterFieldStorageAddForm(array &$form, FormStateInterface $form_state): void {
    $entityTypeId = $form_state->get('entity_type_id');
    $bundle = $form_state->get('bundle');

    if (!$entityTypeId || !$bundle) {
      return;
    }

    if ($this->combiFieldManager->isBundleAllowed($entityTypeId, $bundle)) {
      return;
    }

    if (isset($form['add']['new_storage_type']['#options'])) {
      foreach ($form['add']['new_storage_type']['#options'] as $group => $options) {
        if (is_array($options)) {
          foreach (array_keys($options) as $key) {
            if ($key === 'combi_field' || str_starts_with((string) $key, 'combi_field:')) {
              unset($form['add']['new_storage_type']['#options'][$group][$key]);
            }
          }
          if (empty($form['add']['new_storage_type']['#options'][$group])) {
            unset($form['add']['new_storage_type']['#options'][$group]);
          }
        }
      }
    }
  }

}
