<?php

/**
 * @file
 * Hooks and API documentation provided by the Combi Field module.
 */

use Drupal\combi_field\CombiFieldTypeInterface;

/**
 * @defgroup combi_field_api Combi Field API
 * @{
 * Programmatic management of CombiFieldType entities and bundle attachment.
 *
 * @section sec_overview Overview
 * Combi Field (`combi_field`) provides exportable `CombiFieldType`
 * configuration entities (`combi_field.combi_field_type.*`) and exposes each
 * definition as a `combi_field:{id}` field type plugin derivative.
 *
 * @section sec_manager Programmatic Usage (`combi_field.manager`)
 * Use the `combi_field.manager` service
 * (\Drupal\combi_field\CombiFieldManagerInterface) to create composite field
 * definitions, attach subfields or nested child Combi fields, and bind them
 * to content entity bundles:
 * @code
 * $manager = \Drupal::service('combi_field.manager');
 *
 * // 1. Create a child Combi field (CTA Button).
 * $manager->createCombiFieldType('cta_button', 'CTA Button', 'A button with label and URL.');
 * $manager->addSubfield('cta_button', 'button_text', 'string', [
 *   'label' => 'Button text',
 *   'required' => TRUE,
 * ]);
 * $manager->addSubfield('cta_button', 'button_link', 'link', [
 *   'label' => 'Button URL',
 * ]);
 *
 * // 2. Create a parent Combi field (Hero Section) containing the child group.
 * $manager->createCombiFieldType('hero_section', 'Hero Section', 'Banner with headline and repeating buttons.');
 * $manager->addSubfield('hero_section', 'headline', 'string', [
 *   'label' => 'Headline',
 *   'required' => TRUE,
 * ]);
 * $manager->addSubfield('hero_section', 'actions', 'combi_field:cta_button', [
 *   'label' => 'Action buttons',
 *   'cardinality' => -1,
 * ]);
 *
 * // 3. Attach the parent Combi field to the Article content type.
 * $manager->attachToBundle('hero_section', 'node', 'article', 'field_hero', 'Hero Section');
 * @endcode
 * @}
 */

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Alter the allowed subfield types available for a Combi field.
 *
 * @param array &$allowed_types
 *   An associative array of allowed field type plugin definitions keyed by
 *   plugin ID.
 * @param string|null $parent_combi_type_id
 *   The machine name of the parent CombiFieldType entity, or NULL if global.
 */
function hook_combi_field_allowed_types_alter(array &$allowed_types, ?string $parent_combi_type_id): void {
  if ($parent_combi_type_id === 'cta_button') {
    unset($allowed_types['entity_reference']);
  }
}

/**
 * Respond to a CombiFieldType configuration entity being saved.
 *
 * @param \Drupal\combi_field\CombiFieldTypeInterface $combi_field_type
 *   The CombiFieldType configuration entity that was saved.
 */
function hook_combi_field_type_update(CombiFieldTypeInterface $combi_field_type): void {
  \Drupal::logger('combi_field')->notice('Updated Combi field %label.', [
    '%label' => $combi_field_type->label(),
  ]);
}

/**
 * @} End of "addtogroup hooks".
 */
