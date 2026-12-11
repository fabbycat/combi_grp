<?php

declare(strict_types=1);

namespace Drupal\combi_field;

/**
 * Defines the facade contract for managing Combi fields and attachments.
 *
 * Acts as the primary public entry point for forms, controllers, and external
 * callers, delegating discovery, subfield building, and host bundle attachment
 * to dedicated collaborator services.
 *
 * @see \Drupal\combi_field\CombiFieldManager
 * @see \Drupal\combi_field\Service\CombiFieldDiscoveryInterface
 * @see \Drupal\combi_field\Service\CombiFieldSubfieldBuilderInterface
 * @see \Drupal\combi_field\Service\CombiFieldBundleAttacherInterface
 */
interface CombiFieldManagerInterface {

  /**
   * Returns all field type plugin definitions permitted for a Combi field.
   *
   * Filtering follows three stages:
   * 1. Intersects all installed Drupal field types with the site
   *    administrator's
   *    enabled types in 'combi_field.settings:allowed_field_types'.
   * 2. Injects a virtual 'media' preset backed by 'entity_reference' when the
   *    Media module is installed and enabled in settings.
   * 3. When $parentCombiTypeId is provided and max_depth allows nesting,
   *    appends the inline 'combi_group' wrapper plus any other 'combi_field:*'
   *    derivatives that do not cause a cycle or exceed max_depth.
   *
   * @param string|null $parentCombiTypeId
   *   (optional) The machine name of the parent CombiFieldType being edited.
   *   Pass NULL when retrieving top-level non-composite field types.
   *
   * @return array
   *   An associative array of field type plugin definitions keyed by plugin ID
   *   (e.g. 'string', 'link', 'media', 'combi_group', 'combi_field:cta').
   */
  public function getAllowedFieldTypes(?string $parentCombiTypeId = NULL): array;

  /**
   * Loads and recursively expands all subfields for a CombiFieldType.
   *
   * Raw CombiFieldType config only stores the immediate level of subfields.
   * This method walks every inline 'combi_group' wrapper and referenced
   * 'combi_field:*' derivative, populating a 'nested_subfields' key on each
   * nested node so widgets, formatters, and SQL schema builders can traverse
   * the full tree in a single pass.
   *
   * @param string $combiTypeId
   *   The machine name of the CombiFieldType config entity to expand.
   * @param string[] $visited
   *   (optional) Internal recursion guard tracking visited CombiFieldType IDs
   *   to prevent infinite loops on malformed config. Defaults to [].
   *
   * @return array<string, array<string, mixed>>
   *   The expanded subfields tree keyed by subfield machine name, or an empty
   *   array if the CombiFieldType does not exist.
   */
  public function getExpandedSubfields(string $combiTypeId, array $visited = []): array;

  /**
   * Calculates the deepest nested subtree contained inside a CombiFieldType.
   *
   * Traverses both referenced 'combi_field:*' types and inline 'combi_group'
   * wrappers recursively. Returns 1 for a flat Combi field containing only
   * leaf subfields.
   *
   * @param string $combiTypeId
   *   The machine name of the CombiFieldType (or virtual 'type::group' path).
   *
   * @return int
   *   The maximum nesting depth of the subtree rooted at $combiTypeId.
   */
  public function getSubtreeDepth(string $combiTypeId): int;

  /**
   * Calculates the deepest ancestor chain above a given CombiFieldType.
   *
   * Used to verify that adding a child or subgroup inside $targetId will not
   * push an existing parent Combi field past the configured max_depth.
   * Returns 0 when $targetId is not referenced by any other Combi field.
   *
   * @param string $targetId
   *   The machine name of the CombiFieldType to inspect.
   *
   * @return int
   *   The maximum number of ancestor levels above $targetId (0 or greater).
   */
  public function getAncestorDepth(string $targetId): int;

  /**
   * Checks whether a host entity type and bundle can attach Combi fields.
   *
   * When 'combi_field.settings:allowed_entity_bundles' is empty, all content
   * entity bundles are allowed by default. Otherwise, only explicitly
   * enabled entity_type => bundle pairs return TRUE.
   *
   * @param string $entityTypeId
   *   The target host entity type machine name (e.g. 'node', 'block_content').
   * @param string $bundle
   *   The target bundle machine name (e.g. 'article', 'page').
   *
   * @return bool
   *   TRUE if Combi fields may be attached to the bundle, FALSE otherwise.
   */
  public function isBundleAllowed(string $entityTypeId, string $bundle): bool;

  /**
   * Determines whether nesting a child Combi type would form a circular loop.
   *
   * For example, if Type A contains Type B, adding Type A inside Type B (or
   * inside any descendant of Type B) creates an infinite cycle and returns
   * TRUE.
   *
   * @param string $parentId
   *   The machine name of the parent CombiFieldType receiving the child.
   * @param string $candidateChildId
   *   The machine name of the candidate child CombiFieldType being added.
   *
   * @return bool
   *   TRUE if adding $candidateChildId would create a cycle, FALSE if safe.
   */
  public function wouldCreateCycle(string $parentId, string $candidateChildId): bool;

  /**
   * Creates or loads and saves a CombiFieldType configuration entity.
   *
   * If a CombiFieldType with $id already exists, it is loaded and saved;
   * otherwise a new config entity is created with the provided label and
   * description.
   *
   * @param string $id
   *   The unique machine name for the CombiFieldType (e.g. 'hero_section').
   * @param string $label
   *   The human-readable administrative label (e.g. 'Hero Section').
   * @param string $description
   *   (optional) Administrative help text describing the field's purpose.
   *
   * @return \Drupal\combi_field\CombiFieldTypeInterface
   *   The saved CombiFieldType configuration entity.
   */
  public function createCombiFieldType(string $id, string $label, string $description = ''): CombiFieldTypeInterface;

  /**
   * Validates and adds a subfield or inline subgroup to a CombiFieldType.
   *
   * Resolves default storage settings, field settings, widget, and formatter
   * for leaf fields, inserts the configuration at the requested subgroup path,
   * clears cached field definitions, and synchronises any attached SQL tables.
   *
   * @param string $combiTypeId
   *   The machine name of the target CombiFieldType config entity.
   * @param string $subfieldName
   *   The unique machine name for the new subfield (max 16 characters).
   * @param string $fieldTypeId
   *   The field type plugin ID (e.g. 'string', 'link', 'media', 'combi_group',
   *   or 'combi_field:cta_button').
   * @param array<string, mixed> $options
   *   (optional) Configuration overrides including 'label', 'description',
   *   'cardinality', 'required', 'translatable', 'weight', 'storage_settings',
   *   'field_settings', 'widget_type', 'widget_settings', 'formatter_type',
   *   'formatter_settings', and 'default_value'.
   * @param string $parentPath
   *   (optional) Dot-separated path of parent 'combi_group' machine names
   *   (e.g. 'header_group.cta_group') when adding inside an inline subgroup.
   *   Defaults to '' (root level).
   *
   * @throws \InvalidArgumentException
   *   Thrown if the field type is disallowed, the CombiFieldType does not
   *   exist, max_depth would be exceeded, the parent subgroup path is invalid,
   *   or a subfield with $subfieldName already exists at that level.
   */
  public function addSubfield(string $combiTypeId, string $subfieldName, string $fieldTypeId, array $options = [], string $parentPath = ''): void;

  /**
   * Attaches a CombiFieldType to a target host entity type and bundle.
   *
   * Validates that the bundle is permitted and that all generated SQL column
   * identifiers fit within MySQL/MariaDB's 64-character limit, creates the
   * FieldStorageConfig (forcing unlimited -1 row cardinality) and bundle
   * FieldConfig, and enables 'combi_field_default' on the default form and
   * view displays.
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
   *   (optional) Requested cardinality; Combi fields always store hierarchical
   *   rows using unlimited (-1) storage cardinality.
   *
   * @throws \InvalidArgumentException
   *   Thrown if the target entity type and bundle are not enabled in settings.
   * @throws \Drupal\Core\Field\FieldException
   *   Thrown if any generated SQL column name exceeds MySQL/MariaDB's
   *   64-character identifier limit.
   */
  public function attachToBundle(string $combiTypeId, string $entityTypeId, string $bundle, string $fieldName, string $label, int $cardinality = -1): void;

}
