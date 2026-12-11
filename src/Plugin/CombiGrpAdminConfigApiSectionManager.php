<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin;

use Drupal\combi_grp\Attribute\CombiGrpAdminConfigApi;
use Drupal\combi_grp\Plugin\CombiGrpAdminConfigApi\CombiGrpAdminConfigApiInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;

/**
 * Manages discovery and instantiation of CombiGrpAdminConfigApi plugins.
 */
final class CombiGrpAdminConfigApiSectionManager extends DefaultPluginManager {

  public function __construct(
    \Traversable $namespaces,
    CacheBackendInterface $cache_backend,
    ModuleHandlerInterface $module_handler,
  ) {
    parent::__construct(
      'Plugin/CombiGrpAdminConfigApi',
      $namespaces,
      $module_handler,
      CombiGrpAdminConfigApiInterface::class,
      CombiGrpAdminConfigApi::class,
    );
    $this->alterInfo('combi_grp_settings_section_info');
    $this->setCacheBackend($cache_backend, 'combi_grp_settings_section_plugins');
  }

  /**
   * Instantiates all section plugins targeting a given form ID, sorted by weight.
   *
   * @return \Drupal\combi_grp\Plugin\CombiGrpAdminConfigApi\CombiGrpAdminConfigApiInterface[]
   */
  public function getSectionsForForm(string $formId): array {
    $definitions = array_filter(
      $this->getDefinitions(),
      static fn(array $def): bool => ($def['target_form'] ?? '') === $formId
    );
    uasort($definitions, static fn(array $a, array $b): int => ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0));

    $instances = [];
    foreach (array_keys($definitions) as $pluginId) {
      $instances[$pluginId] = $this->createInstance($pluginId);
    }
    return $instances;
  }

}
