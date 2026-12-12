<?php

declare(strict_types=1);

namespace Drupal\combi_field\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Responds to entity bundle creation events to auto-allow new bundles.
 */
final class BundleHooks {

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Automatically enables newly created bundles when configured in settings.
   *
   * @param string $entity_type_id
   *   The entity type machine name (for example, 'node' or 'media').
   * @param string $bundle
   *   The newly created bundle machine name (for example, 'article').
   */
  #[Hook('entity_bundle_create')]
  public function onEntityBundleCreate(string $entity_type_id, string $bundle): void {
    $factory = $this->configFactory;
    $config = $factory->getEditable('combi_field.settings');
    $allowed = $config->get('allowed_entity_bundles') ?? [];

    // When allowed_entity_bundles is empty, all bundles are already allowed.
    if (empty($allowed)) {
      return;
    }

    $autoAllBundles = (bool) $config->get('auto_allow_new_bundle_types');
    $autoNodeTypes = $entity_type_id === 'node' && (bool) $config->get('auto_allow_new_content_types');
    $autoThisEntity = in_array($entity_type_id, $config->get('auto_allow_entity_types') ?? [], TRUE);

    if ($autoAllBundles || $autoNodeTypes || $autoThisEntity) {
      $allowed[$entity_type_id][$bundle] = $bundle;
      $config->set('allowed_entity_bundles', $allowed)->save();
    }
  }

}
