<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

interface CombiGrpSettingsInterface {

  public const string CONFIG_NAME = 'combi_grp.settings';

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
   * Reads an arbitrary setting from any module's settings config with a fallback.
   */
  public function getSetting(string $key, mixed $default = NULL, string $configName = self::CONFIG_NAME): mixed;

}
