<?php

/**
 * @file
 * Hooks and API documentation provided by the Combi Group module.
 */

use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 * @defgroup combi_grp_api Combi Group API
 * @{
 * Architecture, services, and base classes for hierarchical composite fields.
 *
 * @section sec_overview Overview
 * Combi Group provides dynamic Drupal Schema API column generation,
 * TypedData hydration, and Field UI modal builders for hierarchical, nested
 * composite fields (`parent -> child -> sibling`).
 *
 * Unlike flat field collections or single-blob JSON columns, Combi Group
 * inspects each subfield's native `FieldItemInterface::schema()` definition at
 * runtime and generates strongly typed SQL columns (`longtext`, `int`,
 * `varchar`, `blob`) inside the host entity's `{entity_type}__{field_name}`
 * table.
 *
 * @section sec_services Services
 * - `combi_grp.tree_manager`
 *   (\Drupal\combi_grp\CombiGrpFieldTreeManagerInterface): Builds dynamic
 *   Schema API definitions and TypedData properties, flattens nested arrays
 *   into typed SQL rows, reconstructs trees on load, detects graph cycles,
 *   and synchronizes attached `FieldStorageConfig` tables.
 * - `combi_grp.wizard_builder`
 *   (\Drupal\combi_grp\CombiGrpFieldWizardBuilderInterface): Preloads Field UI
 *   category icon libraries and renders core-style field selection card grids.
 *
 * @section sec_submodules Building Custom Submodules
 * To build a custom composite field module on top of Combi Group:
 * 1. Declare `combi_grp:combi_grp` as a dependency in your
 *    `.info.yml` file.
 * 2. Extend the three abstract field plugin base classes:
 *    - `\Drupal\combi_grp\Plugin\Field\FieldType\NestedFieldItemBase`
 *    - `\Drupal\combi_grp\Plugin\Field\FieldWidget\CombiGrpFieldWidgetBase`
 *    - `\Drupal\combi_grp\Plugin\Field\FieldFormatter\CombiGrpFieldFormatterBase`
 * 3. Implement `resolveCombiGrpSubfieldDefinitions()` on each subclass to return an
 *    associative array of normalized subfield configurations keyed by machine
 *    name (with `nested_subfields` expanded recursively for child groups).
 * 4. Ensure attached `FieldStorageConfig` entities enforce `cardinality = -1`
 *    so all flattened tree rows are persisted, and call
 *    `CombiGrpFieldTreeManagerInterface::syncAttachedFieldStorage()` whenever
 *    subfield schemas change.
 *
 * Example implementation of `resolveCombiGrpSubfieldDefinitions()`:
 * @code
 * protected static function resolveCombiGrpSubfieldDefinitions(FieldStorageDefinitionInterface $field_definition): array {
 *   return [
 *     'headline' => [
 *       'name' => 'headline',
 *       'label' => 'Headline',
 *       'description' => 'Section heading.',
 *       'type' => 'string',
 *       'cardinality' => 1,
 *       'weight' => 0,
 *       'display_weight' => 0,
 *       'label_display' => 'hidden',
 *       'required' => TRUE,
 *       'translatable' => TRUE,
 *       'storage_settings' => ['max_length' => 255],
 *       'field_settings' => [],
 *       'default_value' => [],
 *       'widget_type' => 'string_textfield',
 *       'widget_settings' => [],
 *       'formatter_type' => 'string',
 *       'formatter_settings' => [],
 *     ],
 *     'items' => [
 *       'name' => 'items',
 *       'label' => 'Child Items',
 *       'type' => 'my_module:child_item',
 *       'cardinality' => -1,
 *       'weight' => 1,
 *       'display_weight' => 1,
 *       'label_display' => 'hidden',
 *       'widget_type' => 'my_module_widget',
 *       'formatter_type' => 'my_module_formatter',
 *       'nested_subfields' => [
 *         // Child subfield definitions...
 *       ],
 *     ],
 *   ];
 * }
 * @endcode
 * @}
 */

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Alter normalized subfield definitions before schema or widget hydration.
 *
 * Note: Implement this hook in your submodule or site code if you expose
 * dynamic alteration of composite field trees.
 *
 * @param array &$subfields
 *   An associative array of subfield definitions keyed by machine name.
 * @param \Drupal\Core\Field\FieldDefinitionInterface|\Drupal\Core\Field\FieldStorageDefinitionInterface $field_definition
 *   The host composite field definition or storage definition.
 */
function hook_combi_grp_subfields_alter(array &$subfields, FieldDefinitionInterface|FieldStorageDefinitionInterface $field_definition): void {
  if (isset($subfields['headline'])) {
    $subfields['headline']['required'] = TRUE;
  }
}

/**
 * @} End of "addtogroup hooks".
 */
