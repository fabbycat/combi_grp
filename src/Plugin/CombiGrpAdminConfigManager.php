<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin;

use Drupal\combi_grp\Attribute\CombiGrpAdminConfig;
use Drupal\combi_grp\Plugin\CombiGrpAdminConfig\CombiGrpAdminConfigInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;

/**
 * Manages discovery and instantiation of CombiGrpAdminConfig plugins.
 *
 * Extends Drupal's DefaultPluginManager to scan all enabled modules for classes
 * inside the 'Plugin/CombiGrpAdminConfig' namespace annotated with the
 * #[CombiGrpAdminConfig] PHP 8 attribute. Discovered plugin definitions are
 * cached in the discovery cache bin and can be altered by other modules via
 * hook_combi_grp_settings_section_info_alter().
 *
 * Registered in 'combi_grp.services.yml' using 'parent: default_plugin_manager'
 * so Drupal's dependency injection container supplies the module namespaces,
 * cache backend, and module handler automatically.
 *
 * @see \Drupal\combi_grp\Attribute\CombiGrpAdminConfig
 * @see \Drupal\combi_grp\Plugin\CombiGrpAdminConfig\CombiGrpAdminConfigInterface
 * @see \Drupal\combi_grp\Plugin\CombiGrpAdminConfig\CombiGrpAdminConfigBase
 * @see \Drupal\combi_grp\Form\CombiGrpAdminConfigFormBase
 */
final class CombiGrpAdminConfigManager extends DefaultPluginManager {

  /**
   * Constructs a CombiGrpAdminConfigManager object.
   *
   * @param \Traversable $namespaces
   *   An object that implements \Traversable which contains the root paths
   *   keyed by the corresponding namespace to look for plugin implementations.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   The discovery cache backend used to store parsed plugin definitions
   *   across requests until caches are cleared.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler used to invoke info alter hooks and verify that
   *   plugin providers are enabled.
   */
  public function __construct(
    \Traversable $namespaces,
    CacheBackendInterface $cache_backend,
    ModuleHandlerInterface $module_handler,
  ) {
    parent::__construct(
      'Plugin/CombiGrpAdminConfig',
      $namespaces,
      $module_handler,
      CombiGrpAdminConfigInterface::class,
      CombiGrpAdminConfig::class,
    );
    $this->alterInfo('combi_grp_admin_config_info');
    $this->setCacheBackend($cache_backend, 'combi_grp_admin_config_info');
  }

  /**
   * Instantiates all section plugins targeting a given form ID.
   *
   * Filters discovered plugin definitions to those whose 'target_form' matches
   * $formId, sorts them in ascending order by 'weight' (defaulting to 0), and
   * creates a ready-to-use plugin instance for each matching definition.
   *
   * @param string $formId
   *   The unique form ID (returned by FormInterface::getFormId()) whose
   *   attached configuration sections should be loaded.
   *
   * @return \Drupal\combi_grp\Plugin\CombiGrpAdminConfig\CombiGrpAdminConfigInterface[]
   *   An associative array of instantiated section plugins keyed by plugin ID
   *   and ordered by ascending weight.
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
