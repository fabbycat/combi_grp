<?php

declare(strict_types=1);

namespace Drupal\combi_field\Service;

/**
 * Defines the contract for building and persisting Combi subfield configs.
 *
 * Encapsulates validation (allowed types and depth limits), default widget and
 * formatter resolution, recursive insertion into nested inline subgroups, and
 * cache/schema synchronisation after a CombiFieldType entity is saved.
 */
interface CombiFieldSubfieldBuilderInterface {

  /**
   * Validates and adds a subfield or inline subgroup to a CombiFieldType.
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

}
