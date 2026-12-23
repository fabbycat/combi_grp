<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\ImageToolkit\ImageToolkitManager;

/**
 *
 */
final readonly class CombiGrpSettings implements CombiGrpSettingsInterface {

  public function __construct(
    private ConfigFactoryInterface $configFactory,
    private ImageToolkitManager $imageToolkitManager,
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
  public function areIconsEnabled(): bool {
    return (bool) $this->getSetting('icons.enabled', FALSE);
  }

  /**
   *
   */
  public function getIconUploadDirectory(): string {
    return (string) $this->getSetting('icons.upload_directory', 'public://combi-grp-icons');
  }

  /**
   *
   */
  public function getIconFilenamePrefix(): string {
    return (string) $this->getSetting('icons.filename_prefix', '');
  }

  /**
   *
   */
  public function getIconFilenameSuffix(): string {
    return (string) $this->getSetting('icons.filename_suffix', '');
  }

  /**
   *
   */
  public function getAvailableToolkitIconExtensions(): array {
    $toolkit = $this->imageToolkitManager->getDefaultToolkit();
    $extensions = $toolkit !== FALSE ? $toolkit->getSupportedExtensions() : [];

    // Include SVG alongside raster formats reported by the active image toolkit.
    $extensions[] = 'svg';
    $extensions = array_unique(array_map('strtolower', $extensions));
    sort($extensions);

    $options = [];
    foreach ($extensions as $ext) {
      $options[$ext] = strtoupper($ext) . ' (.' . $ext . ')';
    }

    return $options;
  }

  /**
   *
   */
  public function getIconMediaBundles(): array {
    $bundles = $this->getSetting('icons.media_bundles', []);
    return is_array($bundles) ? array_values($bundles) : [];
  }

  /**
   *
   */
  public function getAllowedIconExtensions(): array {
    $available = array_keys($this->getAvailableToolkitIconExtensions());
    $configured = $this->getSetting('icons.allowed_extensions', []);

    if (!is_array($configured) || $configured === []) {
      return $available;
    }

    // Intersect saved choices with currently supported toolkit formats.
    $valid = array_values(array_intersect(array_map('strtolower', $configured), $available));
    return $valid !== [] ? $valid : $available;
  }

  /**
   *
   */
  public function getIconMaxWidth(): int {
    return max(0, (int) $this->getSetting('icons.max_width', 64));
  }

  /**
   *
   */
  public function getIconMaxHeight(): int {
    return max(0, (int) $this->getSetting('icons.max_height', 64));
  }

  /**
   *
   */
  public function getSetting(string $key, mixed $default = NULL, string $configName = self::CONFIG_NAME): mixed {
    $value = $this->configFactory->get($configName)->get($key);
    return $value ?? $default;
  }

  /**
   *
   */
  public function getHostEntityPolicy(string $entityTypeId): array {
    $policies = $this->getSetting('host_bundle_policies', []);
    $policy = is_array($policies) ? ($policies[$entityTypeId] ?? []) : [];

    return [
      'allow_all' => (bool) ($policy['allow_all'] ?? FALSE),
      'allow_on_install' => (bool) ($policy['allow_on_install'] ?? FALSE),
      'allow_on_create' => (bool) ($policy['allow_on_create'] ?? FALSE),
      'bundles' => is_array($policy['bundles'] ?? NULL) ? array_values($policy['bundles']) : [],
    ];
  }

  /**
   *
   */
  public function isHostBundleAllowed(string $entityTypeId, string $bundleId): bool {
    if ($entityTypeId === 'combi_grp') {
      return FALSE;
    }

    $policies = $this->getSetting('host_bundle_policies', []);
    if (!is_array($policies) || $policies === []) {
      return TRUE;
    }

    $policy = $this->getHostEntityPolicy($entityTypeId);
    if ($policy['allow_all']) {
      return TRUE;
    }

    return in_array($bundleId, $policy['bundles'], TRUE);
  }

  /**
   *
   */
  public function getFieldCategoryPolicy(string $categoryId): array {
    $policies = $this->getSetting('field_type_policies', []);
    $policy = is_array($policies) ? ($policies[$categoryId] ?? []) : [];

    return [
      'allow_all' => (bool) ($policy['allow_all'] ?? FALSE),
      'allow_on_install' => (bool) ($policy['allow_on_install'] ?? FALSE),
      'allow_on_create' => (bool) ($policy['allow_on_create'] ?? FALSE),
      'field_types' => is_array($policy['field_types'] ?? NULL) ? array_values($policy['field_types']) : [],
    ];
  }

  /**
   *
   */
  public function isFieldTypeAllowed(string $fieldTypeId, string $categoryId = 'general'): bool {
    if (str_starts_with($fieldTypeId, 'combi_grp_ref')) {
      return FALSE;
    }

    $policies = $this->getSetting('field_type_policies', []);
    if (!is_array($policies) || $policies === []) {
      return TRUE;
    }

    $policy = $this->getFieldCategoryPolicy($categoryId);
    if ($policy['allow_all']) {
      return TRUE;
    }

    return in_array($fieldTypeId, $policy['field_types'], TRUE);
  }

}
