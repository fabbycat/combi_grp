<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 *
 */
final readonly class CombiGrpSettings implements CombiGrpSettingsInterface {

  public function __construct(
    private ConfigFactoryInterface $configFactory,
  ) {}

  /**
   *
   */
  public function getMaxNestedGroups(): int {
    return max(0, (int) $this->getSetting('max_nested_groups', 0));
  }

  /**
   *
   */
  public function getMaxFieldsPerGroup(): int {
    return max(0, (int) $this->getSetting('max_fields_per_group', 0));
  }

  /**
   *
   */
  public function getDefaultCardinality(): int {
    return (int) $this->getSetting('default_cardinality', -1);
  }

  /**
   *
   */
  public function isStrictQuotaEnforcement(): bool {
    return (bool) $this->getSetting('strict_quota_enforcement', TRUE);
  }

  /**
   *
   */
  public function getSetting(string $key, mixed $default = NULL, string $configName = self::CONFIG_NAME): mixed {
    $value = $this->configFactory->get($configName)->get($key);
    return $value ?? $default;
  }

}
