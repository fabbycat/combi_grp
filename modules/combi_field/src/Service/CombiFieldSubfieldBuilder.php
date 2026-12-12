<?php

declare(strict_types=1);

namespace Drupal\combi_field\Service;

use Drupal\combi_grp\CombiGrpFieldTreeManagerInterface;
use Drupal\Component\Plugin\Discovery\CachedDiscoveryInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\Field\WidgetPluginManager;

/**
 * Builds and persists subfield definitions onto CombiFieldType entities.
 *
 * This service encapsulates the full write lifecycle when a new subfield or
 * inline subgroup is added to a CombiFieldType configuration entity:
 * 1. Validates that the requested field type is enabled, does not form a
 *    circular reference, and stays within 'combi_field.settings:max_depth'.
 * 2. Normalises the subfield configuration array—building either a structural
 *    'combi_group' container or a leaf/composite field enriched with default
 *    storage settings, field settings, widget, and formatter plugins (plus
 *    Media Library defaults when $fieldTypeId is 'media').
 * 3. Walks any dot-separated parent subgroup path ('group_a.group_b') to
 *    insert the new subfield at the target nesting level and assigns default
 *    weights.
 * 4. Saves the updated CombiFieldType entity, clears cached field plugin
 *    definitions, and synchronises any attached host SQL storage tables.
 *
 * @see \Drupal\combi_field\Service\CombiFieldSubfieldBuilderInterface
 * @see \Drupal\combi_field\CombiFieldManager::addSubfield()
 * @see \Drupal\combi_field\Service\CombiFieldDiscoveryInterface
 */
final class CombiFieldSubfieldBuilder implements CombiFieldSubfieldBuilderInterface {

  /**
   * Constructs a CombiFieldSubfieldBuilder service.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager used to load and save CombiFieldType config
   *   entities.
   * @param \Drupal\Core\Field\FieldTypePluginManagerInterface $fieldTypeManager
   *   The field type plugin manager used to look up plugin metadata, default
   *   storage/field settings, and clear cached derivative definitions after
   *   config changes.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory used to read 'combi_field.settings:max_depth'
   *   when validating inline subgroup nesting limits.
   * @param \Drupal\combi_grp\CombiGrpFieldTreeManagerInterface $treeManager
   *   The shared tree manager used to synchronise attached host field SQL
   *   tables whenever a CombiFieldType schema changes.
   * @param \Drupal\Core\Field\WidgetPluginManager $widgetManager
   *   The field widget plugin manager used to check whether
   *   'media_library_widget' is installed when normalising 'media' subfields.
   * @param \Drupal\combi_field\Service\CombiFieldDiscoveryInterface $discovery
   *   The discovery service used to verify that the requested field type is
   *   permitted and to calculate ancestor nesting depth.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected FieldTypePluginManagerInterface $fieldTypeManager,
    protected ConfigFactoryInterface $configFactory,
    protected CombiGrpFieldTreeManagerInterface $treeManager,
    protected WidgetPluginManager $widgetManager,
    protected CombiFieldDiscoveryInterface $discovery,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function addSubfield(string $combiTypeId, string $subfieldName, string $fieldTypeId, array $options = [], string $parentPath = ''): void {
    $this->assertFieldTypeAllowed($combiTypeId, $fieldTypeId);

    /** @var \Drupal\combi_field\CombiFieldTypeInterface|null $combiType */
    $combiType = $this->entityTypeManager->getStorage('combi_field_type')->load($combiTypeId);
    if (!$combiType) {
      throw new \InvalidArgumentException(sprintf('CombiFieldType "%s" does not exist.', $combiTypeId));
    }

    $pathSegments = $parentPath === '' ? [] : explode('.', $parentPath);
    $this->assertSubgroupDepthAllowed($combiTypeId, $subfieldName, $fieldTypeId, count($pathSegments));

    $subfieldConfig = $fieldTypeId === 'combi_group'
      ? $this->buildGroupSubfield($subfieldName, $options)
      : $this->buildLeafSubfield($subfieldName, $fieldTypeId, $options);

    $subfields = $combiType->getSubfields();
    $this->insertSubfieldAtPath($subfields, $pathSegments, $subfieldConfig);
    $combiType->set('subfields', $subfields)->save();

    $this->refreshPluginDefinitions($combiTypeId);
  }

  /**
   * Asserts that $fieldTypeId is permitted for the given CombiFieldType.
   *
   * @param string $combiTypeId
   *   The target CombiFieldType machine name.
   * @param string $fieldTypeId
   *   The candidate subfield type plugin ID.
   *
   * @throws \InvalidArgumentException
   *   Thrown when $fieldTypeId is not enabled or fails cycle/depth rules.
   */
  protected function assertFieldTypeAllowed(string $combiTypeId, string $fieldTypeId): void {
    if ($fieldTypeId === 'combi_group') {
      return;
    }
    $allowed = $this->discovery->getAllowedFieldTypes($combiTypeId);
    if (!isset($allowed[$fieldTypeId]) && !($fieldTypeId === 'entity_reference' && isset($allowed['media']))) {
      throw new \InvalidArgumentException(sprintf(
        'Field type "%s" is disabled, exceeds max subgroup depth, or creates a circular dependency.',
        $fieldTypeId
      ));
    }
  }

  /**
   * Asserts that adding an inline subgroup stays within configured max_depth.
   *
   * @param string $combiTypeId
   *   The target CombiFieldType machine name.
   * @param string $subfieldName
   *   The machine name of the subgroup being added.
   * @param string $fieldTypeId
   *   The field type plugin ID; validation only applies to 'combi_group'.
   * @param int $pathDepth
   *   The number of parent subgroup segments above the insertion point.
   *
   * @throws \InvalidArgumentException
   *   Thrown when adding the subgroup would reach or exceed max_depth.
   */
  protected function assertSubgroupDepthAllowed(string $combiTypeId, string $subfieldName, string $fieldTypeId, int $pathDepth): void {
    $maxDepth = (int) ($this->configFactory->get('combi_field.settings')->get('max_depth') ?? 3);
    if ($maxDepth === 0) {
      return;
    }

    $ancestorDepth = $this->discovery->getAncestorDepth($combiTypeId);
    // Root CombiFieldType is level 1; a subgroup at $pathDepth creates a wrapper at level ($ancestorDepth + $pathDepth + 2).
    if ($fieldTypeId === 'combi_group') {
      $newWrapperLevel = $ancestorDepth + $pathDepth + 2;
      if ($newWrapperLevel > $maxDepth) {
        throw new \InvalidArgumentException(sprintf(
          'Adding subgroup "%s" (level %d) exceeds max subgroup depth of %d.',
          $subfieldName,
          $newWrapperLevel,
          $maxDepth
        ));
      }
      return;
    }

    // Leaf/composite subfields inside a subgroup at $pathDepth sit at wrapper level ($ancestorDepth + $pathDepth + 1).
    $containerLevel = $ancestorDepth + $pathDepth + 1;
    if ($containerLevel > $maxDepth) {
      throw new \InvalidArgumentException(sprintf(
        'Adding subfield "%s" exceeds max subgroup depth of %d.',
        $subfieldName,
        $maxDepth
      ));
    }
  }

  /**
   * Constructs the configuration array for an inline 'combi_group' wrapper.
   *
   * Unlike leaf fields, a 'combi_group' holds no SQL columns of its own; it
   * acts as a structural container with a 'subfields' array for child items.
   *
   * @param string $subfieldName
   *   The machine name of the inline subgroup.
   * @param array<string, mixed> $options
   *   Optional overrides for label, cardinality, weights, and child subfields.
   *
   * @return array<string, mixed>
   *   The normalised subgroup configuration array ready to save into config.
   */
  protected function buildGroupSubfield(string $subfieldName, array $options): array {
    return [
      'name' => $subfieldName,
      'label' => $options['label'] ?? ucfirst(str_replace('_', ' ', $subfieldName)),
      'description' => $options['description'] ?? '',
      'type' => 'combi_group',
      'group_style' => $options['group_style'] ?? 'basic_group',
      'cardinality' => (int) ($options['cardinality'] ?? 1),
      'weight' => (int) ($options['weight'] ?? 0),
      'display_weight' => (int) ($options['display_weight'] ?? ($options['weight'] ?? 0)),
      'label_display' => $options['label_display'] ?? 'above',
      'required' => (bool) ($options['required'] ?? FALSE),
      'translatable' => (bool) ($options['translatable'] ?? TRUE),
      'subfields' => $options['subfields'] ?? [],
    ];
  }

  /**
   * Constructs the configuration array for a leaf or referenced Combi field.
   *
   * Resolves the plugin's default storage settings, field settings, widget,
   * and formatter when explicit overrides are omitted in $options.
   *
   * @param string $subfieldName
   *   The machine name of the subfield.
   * @param string $fieldTypeId
   *   The field type plugin ID (or 'media', which normalises to
   *   'entity_reference').
   * @param array<string, mixed> $options
   *   Optional configuration overrides for settings, widget, and formatter.
   *
   * @return array<string, mixed>
   *   The normalised subfield configuration array ready to save into config.
   */
  protected function buildLeafSubfield(string $subfieldName, string $fieldTypeId, array $options): array {
    if ($fieldTypeId === 'media') {
      $fieldTypeId = 'entity_reference';
      $options = $this->applyMediaDefaults($options);
    }

    $definition = $this->fieldTypeManager->getDefinition($fieldTypeId);
    return [
      'name' => $subfieldName,
      'label' => $options['label'] ?? ucfirst(str_replace('_', ' ', $subfieldName)),
      'description' => $options['description'] ?? '',
      'type' => $fieldTypeId,
      'cardinality' => (int) ($options['cardinality'] ?? 1),
      'weight' => (int) ($options['weight'] ?? 0),
      'display_weight' => (int) ($options['display_weight'] ?? ($options['weight'] ?? 0)),
      'label_display' => $options['label_display'] ?? 'above',
      'required' => (bool) ($options['required'] ?? FALSE),
      'translatable' => (bool) ($options['translatable'] ?? TRUE),
      'storage_settings' => $options['storage_settings'] ?? $this->fieldTypeManager->getDefaultStorageSettings($fieldTypeId),
      'field_settings' => $options['field_settings'] ?? $this->fieldTypeManager->getDefaultFieldSettings($fieldTypeId),
      'default_value' => $options['default_value'] ?? [],
      'widget_type' => $options['widget_type'] ?? $definition['default_widget'],
      'widget_settings' => $options['widget_settings'] ?? [],
      'formatter_type' => $options['formatter_type'] ?? $definition['default_formatter'],
      'formatter_settings' => $options['formatter_settings'] ?? [],
    ];
  }

  /**
   * Populates default Media Library settings when $fieldTypeId is 'media'.
   *
   * @param array<string, mixed> $options
   *   The caller's options array.
   *
   * @return array<string, mixed>
   *   The options array enriched with target_type = 'media',
   *   'media_library_widget' (if available), and
   *   'entity_reference_entity_view'.
   */
  protected function applyMediaDefaults(array $options): array {
    $options['storage_settings'] = ['target_type' => 'media'] + ($options['storage_settings'] ?? []);
    if (empty($options['widget_type']) && $this->widgetManager->hasDefinition('media_library_widget')) {
      $options['widget_type'] = 'media_library_widget';
    }
    if (empty($options['formatter_type'])) {
      $options['formatter_type'] = 'entity_reference_entity_view';
    }
    return $options;
  }

  /**
   * Recursively locates the target subgroup path and inserts $newSubfield.
   *
   * Automatically assigns sequential default 'weight' and 'display_weight'
   * values based on the current item count when weight is omitted or 0.
   *
   * @param array<string, mixed> $subfields
   *   The subfields array to mutate by reference.
   * @param string[] $pathSegments
   *   Remaining parent 'combi_group' machine names to traverse.
   * @param array<string, mixed> $newSubfield
   *   The complete subfield configuration array to insert.
   *
   * @throws \InvalidArgumentException
   *   Thrown if a subfield with the same name already exists at the target
   *   level or if any parent subgroup in $pathSegments is missing.
   */
  protected function insertSubfieldAtPath(array &$subfields, array $pathSegments, array $newSubfield): void {
    if (empty($pathSegments)) {
      $name = $newSubfield['name'];
      if (isset($subfields[$name])) {
        throw new \InvalidArgumentException(sprintf('Subfield "%s" already exists at this level.', $name));
      }
      if (!isset($newSubfield['weight']) || $newSubfield['weight'] === 0) {
        $newSubfield['weight'] = count($subfields);
        $newSubfield['display_weight'] = $newSubfield['weight'];
      }
      $subfields[$name] = $newSubfield;
      return;
    }

    $head = array_shift($pathSegments);
    if (isset($subfields[$head]) && ($subfields[$head]['type'] ?? '') === 'combi_group') {
      $subfields[$head]['subfields'] ??= [];
      $this->insertSubfieldAtPath($subfields[$head]['subfields'], $pathSegments, $newSubfield);
      return;
    }

    throw new \InvalidArgumentException(sprintf('Parent subgroup "%s" not found.', $head));
  }

  /**
   * Clears cached field plugin definitions and synchronises SQL tables.
   *
   * When a subfield is added, Drupal's derivative field type definition
   * ('combi_field:{id}') changes its SQL schema. Clearing cached definitions
   * and calling syncAttachedFieldStorage() ensures any host entities already
   * using this Combi field receive the new SQL columns immediately.
   *
   * @param string $combiTypeId
   *   The machine name of the modified CombiFieldType.
   */
  protected function refreshPluginDefinitions(string $combiTypeId): void {
    if ($this->fieldTypeManager instanceof CachedDiscoveryInterface) {
      $this->fieldTypeManager->clearCachedDefinitions();
    }
    $this->treeManager->syncAttachedFieldStorage('combi_field:' . $combiTypeId);
  }

}
