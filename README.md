# Combi Group

**Combi Group** (`combi_grp`) is a base API module for Drupal 12 that provides dynamic Schema API column generation, TypedData hydration, and Field UI modal builders for hierarchical, nested composite fields (`parent -> child -> sibling`).

## Architecture Overview

Unlike flat field-collection solutions or single-blob JSON fields, **Combi Group** inspects each subfield's native Drupal `FieldItemInterface::schema()` definition at runtime and generates strongly typed SQL columns (`longtext`, `int`, `varchar`, `blob`) inside the host entity's `{entity_type}__{field_name}` table.

### Database Storage Model

When a composite field is attached to a content entity bundle (for example, `node__field_hero`), its table contains:

  - **Tree structure columns:**
    - `item_id` (`varchar(64)`): Unique path identifier for the node in the tree (e.g., `root_0.actions.1`).
    - `parent_id` (`varchar(64)`): Points to the parent `item_id` (`NULL` for root items).
    - `sub_delta` (`int`): Sibling order index (`0, 1, 2...`) within the parent branch.
  - **Dynamic Schema API columns:**
    - Every leaf subfield contributes its native Drupal Schema API columns prefixed by its tree path (e.g., `body__value` as `longtext`, `body__format` as `varchar`, `media__target_id` as `int`, `link__uri` as `varchar`, `link__options` as `blob`).

## Services & Public APIs

### 1. Tree & Schema Manager (`combi_grp.tree_manager`)

  - **Interface:** `\Drupal\combi_grp\CombiGrpFieldTreeManagerInterface`
  - **Class:** `\Drupal\combi_grp\CombiGrpFieldTreeManager`

Key methods available to submodules:

  - `buildDynamicSchema(array $subfields, string $prefix = ''): array`
  Recursively builds the Drupal Schema API `columns` and `indexes` array from normalized subfield definitions.
  - `buildDynamicProperties(array $subfields, string $prefix = ''): array`
  Recursively builds TypedData `DataDefinition` objects for each subfield property.
  - `flattenTreesToRows(array $trees, array $subfields): array`
  Flattens nested PHP field arrays into typed SQL row records ready for storage.
  - `buildTreesFromList(FieldItemListInterface $items, array $subfields): array`
  Reconstructs hierarchical `parent -> child -> sibling` arrays from SQL rows on entity load.
  - `createSubfieldStorageDefinition(string $subfieldName, array $subfieldConfig): BaseFieldDefinition`
  Creates an in-memory `BaseFieldDefinition` for hydrating core and contrib widgets/formatters.
  - `createInMemoryFieldConfig(string $subfieldName, array $subfieldConfig, string $targetEntityType = 'node'): FieldConfig`
  Creates an unsaved `FieldConfig` entity for invoking native `FieldItemInterface::fieldSettingsForm()` and `FormatterInterface::settingsForm()`.
  - `syncAttachedFieldStorage(string $derivativeType): void`
  Synchronizes SQL table columns across all attached `FieldStorageConfig` instances via `EntityDefinitionUpdateManagerInterface::updateFieldStorageDefinition()`.
  - `wouldCreateCycle(string $parentId, string $candidateChildId, callable $childrenResolver): bool`
  Detects circular dependencies in directed graphs of nested composite fields.
  - `getSubtreeDepth(string $nodeId, callable $childrenResolver): int`
  Calculates maximum nesting depth for a subtree.

### 2. Field UI Wizard Builder (`combi_grp.wizard_builder`)

  - **Interface:** `\Drupal\combi_grp\CombiGrpFieldWizardBuilderInterface`
  - **Class:** `\Drupal\combi_grp\CombiGrpFieldWizardBuilder`

Key methods for building core-style Field UI selection modals:

  - `attachCategoryLibraries(array &$form): void`
  Preloads all Field UI category icon CSS libraries (including `general` fallback category alterations such as `link`, `comment`, and `media`).
  - `buildCategoryCards(array $allowedDefinitions, string $submitCallback, string $ajaxCallback, string $wrapperId): array`
  Renders Drupal core's `.field-ui-new-storage-type` card grid with category icons and AJAX triggers.

## Creating a Custom Submodule

To build a custom composite field module on top of `combi_grp`, declare `combi_grp:combi_grp` as a dependency in your `.info.yml` file and extend the three abstract field plugin base classes.

### Subfield Definition Array Structure

Submodules pass an associative array of subfield definitions keyed by machine name into the base classes:

```php
\$subfields = [
  'headline' => [
    'name' => 'headline',
    'label' => 'Headline',
    'description' => 'Section heading.',
    'type' => 'string',
    'cardinality' => 1,
    'weight' => 0,
    'display_weight' => 0,
    'label_display' => 'hidden',
    'required' => TRUE,
    'translatable' => TRUE,
    'storage_settings' => ['max_length' => 255],
    'field_settings' => [],
    'default_value' => [],
    'widget_type' => 'string_textfield',
    'widget_settings' => [],
    'formatter_type' => 'string',
    'formatter_settings' => [],
  ],
  'items' => [
    'name' => 'items',
    'label' => 'Child Items',
    'type' => 'my_module:child_item',
    'cardinality' => -1,
    'weight' => 1,
    'display_weight' => 1,
    'label_display' => 'hidden',
    'widget_type' => 'my_module_widget',
    'formatter_type' => 'my_module_formatter',
    // Expand nested child subfields recursively for Schema API & hydration:
    'nested_subfields' => [
      // Child subfield definitions...
    ],
  ],
];
```

### Extending the Base Field Plugins

#### 1. Field Type (`NestedFieldItemBase`)

```php
namespace Drupal\my_module\Plugin\Field\FieldType;

use Drupal\combi_grp\Plugin\Field\FieldType\NestedFieldItemBase;
use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

#[FieldType(
  id: 'my_composite_field',
  label: new TranslatableMarkup('My composite field'),
  default_widget: 'my_composite_widget',
  default_formatter: 'my_composite_formatter',
)]
final class MyCompositeItem extends CombiGrpFieldItemBase {

  protected static function resolveCombiGrpSubfieldDefinitions(FieldStorageDefinitionInterface \$field_definition): array {
    // Return normalized subfield definitions (with nested_subfields expanded).
    return [];
  }

}
```

#### 2. Field Widget (`CombiGrpFieldWidgetBase`)

```php
namespace Drupal\my_module\Plugin\Field\FieldWidget;

use Drupal\combi_grp\Plugin\Field\FieldWidget\CombiGrpFieldWidgetBase;
use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

#[FieldWidget(
  id: 'my_composite_widget',
  label: new TranslatableMarkup('My composite widget'),
  field_types: ['my_composite_field'],
)]
final class MyCompositeWidget extends CombiGrpFieldWidgetBase {

  protected function resolveCombiGrpSubfieldDefinitions(FieldDefinitionInterface \$field_definition): array {
    return [];
  }

}
```

#### 3. Field Formatter (`CombiGrpFieldFormatterBase`)

```php
namespace Drupal\my_module\Plugin\Field\FieldFormatter;

use Drupal\combi_grp\Plugin\Field\FieldFormatter\CombiGrpFieldFormatterBase;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

#[FieldFormatter(
  id: 'my_composite_formatter',
  label: new TranslatableMarkup('My composite formatter'),
  field_types: ['my_composite_field'],
)]
final class MyCompositeFormatter extends CombiGrpFieldFormatterBase {

  protected function resolveCombiGrpSubfieldDefinitions(FieldDefinitionInterface \$field_definition): array {
    return [];
  }

}
```

### Important Storage Requirements

  - **Unlimited SQL row cardinality:** Because hierarchical items flatten into multiple rows per entity inside `{entity_type}__{field_name}`, attached `FieldStorageConfig` entities must use `cardinality = -1` (unlimited) at the storage level.
  - **Schema synchronization:** Whenever subfield definitions change on a field type already attached to content bundles, call `CombiGrpFieldTreeManagerInterface::syncAttachedFieldStorage()` to update the underlying SQL columns.
