<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

/**
 *
 */
interface CombiGrpSettingsInterface {

  public const string CONFIG_NAME = 'combi_grp.settings';
  public const string FIELDS_ADMIN_ROUTE = 'combi_grp.admin_config_fields';
  public const string FIELDS_ADMIN_PATH = '/admin/config/fields';

  /**
   * Maximum allowed nesting depth (0 means unlimited).
   */
  public function getMaxNestedGroups(): int;

  /**
   * Maximum allowed fields per group/subgroup (0 means unlimited).
   */
  public function getMaxFieldsPerGroup(): int;

  /**
   * Default cardinality assigned to newly created subgroups (-1 = unlimited).
   */
  public function getDefaultCardinality(): int;

  /**
   * Whether quota limits are strictly enforced during form validation.
   */
  public function isStrictQuotaEnforcement(): bool;

  /**
   *
   */
  public function areIconsEnabled(): bool;

  /**
   * @return string[]
   */
  public function getIconMediaBundles(): array;

  /**
   * Returns all image extensions supported by the active image toolkit (plus SVG).
   *
   * @return array<string, string>
   *   Map of lowercase file extension => uppercase display label.
   */
  public function getAvailableToolkitIconExtensions(): array;

  /**
   *
   */
  public function getIconUploadDirectory(): string;

  /**
   *
   */
  public function getIconFilenamePrefix(): string;

  /**
   *
   */
  public function getIconFilenameSuffix(): string;

  /**
   * @return string[]
   */
  public function getAllowedIconExtensions(): array;

  /**
   *
   */
  public function getIconMaxWidth(): int;

  /**
   *
   */
  public function getIconMaxHeight(): int;

  /**
   * Reads an arbitrary setting from any module's settings config with a fallback.
   */
  public function getSetting(string $key, mixed $default = NULL, string $configName = self::CONFIG_NAME): mixed;

  /**
   * Returns policy configuration for a specific host entity type.
   *
   * @return array{allow_all: bool, allow_on_install: bool, allow_on_create: bool, bundles: string[]}
   */
  public function getHostEntityPolicy(string $entityTypeId): array;

  /**
   * Checks whether Combi Group fields may be attached to a given entity type and bundle.
   */
  public function isHostBundleAllowed(string $entityTypeId, string $bundleId): bool;

  /**
   * Returns policy configuration for a specific field type category.
   *
   * @return array{allow_all: bool, allow_on_install: bool, allow_on_create: bool, field_types: string[]}
   */
  public function getFieldCategoryPolicy(string $categoryId): array;

  /**
   * Checks whether a given field type plugin ID may be added inside Combi Groups.
   */
  public function isFieldTypeAllowed(string $fieldTypeId, string $categoryId = 'general'): bool;

}
