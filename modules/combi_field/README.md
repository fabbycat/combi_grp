# Combi Field

**Combi Field** (`combi_field`) is a concrete implementation built on **Combi Group** (`combi_grp`). It allows site builders and developers to define reusable, exportable composite field types (`CombiFieldType` config entities) via the Drupal admin UI or programmatically.

## Administration Paths

* **Manage Combi fields:** `/admin/structure/combi_field`
  Create, edit, and delete Combi field definitions, manage subfields, configure form widgets, and configure front-end display formatters.
* **General settings:** `/admin/config/fields-in-fields`
  Configure maximum subgroup nesting depth (`max_depth`).
* **Entity types & bundles:** `/admin/config/fields-in-fields/bundles`
  Restrict which entity types and bundles can attach Combi fields.
* **Allowed field types:** `/admin/config/fields-in-fields/field-types`
  Select which core and contrib field types (including Media references) are permitted inside Combi fields.

## Programmatic API (`combi_field.manager`)

* **Interface:** `\Drupal\combi_field\CombiFieldManagerInterface`
* **Service ID:** `combi_field.manager`

### Example: Creating and Attaching a Nested Combi Field Programmatically

```php
/** @var \Drupal\combi_field\CombiFieldManagerInterface \(manager */\)manager = \Drupal::service('combi_field.manager');

// 1. Create a child Combi field (CTA Button).
\$manager->createCombiFieldType('cta_button', 'CTA Button', 'A button with label and URL.');
\(manager->addSubfield('cta_button', 'button_text', 'string', [ 'label' => 'Button text', 'required' => TRUE, ]);\)manager->addSubfield('cta_button', 'button_link', 'link', [
  'label' => 'Button URL',
]);

// 2. Create a parent Combi field (Hero Section) containing the child Combi field.
\$manager->createCombiFieldType('hero_section', 'Hero Section', 'Banner with headline and repeating buttons.');
\(manager->addSubfield('hero_section', 'headline', 'string', [ 'label' => 'Headline', 'required' => TRUE, ]);\)manager->addSubfield('hero_section', 'actions', 'combi_field:cta_button', [
  'label' => 'Action buttons',
  'cardinality' => -1,
]);

// 3. Attach the parent Combi field to the Article content type.
\$manager->attachToBundle('hero_section', 'node', 'article', 'field_hero', 'Hero Section');
```
