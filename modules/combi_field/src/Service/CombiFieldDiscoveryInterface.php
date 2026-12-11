<?php

declare(strict_types=1);

namespace Drupal\combi_field\Service;

/**
 * Defines the contract for Combi field discovery and nesting graph validation.
 *
 * This service determines which Drupal core, contrib, and nested Combi field
 * types are eligible to be added to a Combi field, checks whether host entity
 * bundles are permitted, and traverses the parent/child graph to prevent
 * circular references or excessive nesting depth.
 */
interface CombiFieldDiscoveryInterface {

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
   * @return array<string, array<string, mixed>>
   *   An associative array of field type plugin definitions keyed by plugin ID
   *   (e.g. 'string', 'link', 'media', 'combi_group', 'combi_field:cta').
   */
  public function getAllowedFieldTypes(?string $parentCombiTypeId = NULL): array;

  /**
   * Checks whether a host entity type and bundle can attach Combi fields.
   *
   * If 'combi_field.settings:allowed_entity_bundles' is empty, all content
   * entity bundles are permitted by default. Otherwise, only explicitly
   * ticked entity_type => bundle pairs return TRUE.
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
   * @param string $parentCombiTypeId
   *   The machine name of the parent CombiFieldType receiving the child.
   * @param string $candidateChildId
   *   The machine name of the candidate child CombiFieldType being added.
   *
   * @return bool
   *   TRUE if adding $candidateChildId would create a cycle, FALSE if safe.
   */
  public function wouldCreateCycle(string $parentCombiTypeId, string $candidateChildId): bool;

  /**
   * Calculates the deepest nested subtree contained inside a CombiFieldType.
   *
   * Traverses both referenced 'combi_field:*' types and inline 'combi_group'
   * wrappers recursively. Returns 1 for a flat Combi field with only leaf
   * subfields.
   *
   * @param string $combiTypeId
   *   The machine name of the CombiFieldType (or virtual 'type::group' path).
   *
   * @return int
   *   The maximum nesting depth of the subtree rooted at $combiTypeId.
   */
  public function getAncestorDepth(string $combiTypeId): int;

  /**
   * Calculates the deepest nested subtree contained inside a CombiFieldType.
   *
   * Recursively walks all nested children rooted at $combiTypeId—including
   * both referenced 'combi_field:*' derivatives and inline 'combi_group'
   * wrappers—to determine how many levels deep the structure extends.
   *
   * Examples:
   * - A flat CombiFieldType containing only leaf Drupal fields returns 1.
   * - A CombiFieldType containing one level of 'combi_group' or nested
   *   'combi_field:*' returns 2.
   *
   * Used during field discovery to filter out candidate child Combi fields
   * whose inclusion would push the overall hierarchy beyond the configured
   * 'combi_field.settings:max_depth' limit.
   *
   * @param string $combiTypeId
   *   The machine name of the CombiFieldType to inspect (or a double-colon
   *   virtual subgroup path such as 'hero_section::cta_group').
   *
   * @return int
   *   The maximum nesting depth of the subtree rooted at $combiTypeId
   *   (1 or greater for existing types).
   *
   * @see \Drupal\combi_field\Service\CombiFieldDiscoveryInterface::getAncestorDepth()
   * @see \Drupal\combi_grp\CombiGrpFieldTreeManagerInterface::getSubtreeDepth()
   */
  public function getSubtreeDepth(string $combiTypeId): int;

}
