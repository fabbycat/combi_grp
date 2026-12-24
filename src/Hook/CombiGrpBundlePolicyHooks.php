<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Hook;

use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 *
 */
final readonly class CombiGrpBundlePolicyHooks {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private EntityTypeBundleInfoInterface $bundleInfo,
    private ConfigFactoryInterface $configFactory,
    private CombiGrpSettingsInterface $settings,
  ) {}

  /**
 *
 */
  #[Hook('entity_insert')]
  public function onBundleEntityInsert(EntityInterface $entity): void {
    if (!$entity instanceof ConfigEntityInterface) {
      return;
    }

    $targetEntityTypeId = $this->resolveTargetContentEntityType($entity->getEntityTypeId());
    if ($targetEntityTypeId === NULL) {
      return;
    }

    $policy = $this->settings->getHostEntityPolicy($targetEntityTypeId);
    $isInstall = $entity->isSyncing();
    $shouldAllow = $policy['allow_all']
      || ($isInstall && $policy['allow_on_install'])
      || (!$isInstall && $policy['allow_on_create']);

    if ($shouldAllow) {
      $this->appendAllowedBundle($targetEntityTypeId, (string) $entity->id());
    }
  }

  /**
 *
 */
  #[Hook('modules_installed')]
  public function onModulesInstalled(array $modules): void {
    if ($modules === []) {
      return;
    }

    foreach ($this->entityTypeManager->getDefinitions() as $entityTypeId => $definition) {
      if ($entityTypeId === 'combi_grp' || !$definition instanceof ContentEntityTypeInterface || !$definition->get('field_ui_base_route')) {
        continue;
      }

      $policy = $this->settings->getHostEntityPolicy((string) $entityTypeId);
      if (!$policy['allow_all'] && !$policy['allow_on_install']) {
        continue;
      }

      foreach (array_keys($this->bundleInfo->getBundleInfo((string) $entityTypeId)) as $bundleId) {
        $this->appendAllowedBundle((string) $entityTypeId, (string) $bundleId);
      }
    }
  }

  /**
   *
   */
  private function resolveTargetContentEntityType(string $bundleConfigEntityTypeId): ?string {
    foreach ($this->entityTypeManager->getDefinitions() as $entityTypeId => $definition) {
      if ($entityTypeId !== 'combi_grp' && $definition instanceof ContentEntityTypeInterface && $definition->getBundleEntityType() === $bundleConfigEntityTypeId) {
        return (string) $entityTypeId;
      }
    }
    return NULL;
  }

  /**
   *
   */
  private function appendAllowedBundle(string $entityTypeId, string $bundleId): void {
    if ($bundleId === '') {
      return;
    }

    $config = $this->configFactory->getEditable(CombiGrpSettingsInterface::CONFIG_NAME);
    $policies = (array) ($config->get('host_bundle_policies') ?? []);
    $existing = (array) ($policies[$entityTypeId]['bundles'] ?? []);

    if (!in_array($bundleId, $existing, TRUE)) {
      $existing[] = $bundleId;
      $policies[$entityTypeId]['bundles'] = $existing;
      $config->set('host_bundle_policies', $policies)->save();
    }
  }

}
