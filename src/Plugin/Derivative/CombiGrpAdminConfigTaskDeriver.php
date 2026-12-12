<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\Derivative;

use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Dynamically generates local task tabs for Combi Group admin settings pages.
 *
 * Referenced by 'combi_grp.links.task.yml', this deriver lets any submodule
 * register a secondary tab under '/admin/config/combi_field' purely through
 * its '*.routing.yml' file—without needing its own '*.links.task.yml' file.
 *
 * To register a tab, a submodule defines a static route beneath
 * '/admin/config/combi_field' and adds two custom route options:
 * - '_combi_grp_settings_tab': The human-readable tab label (required).
 * - '_combi_grp_settings_weight': Integer tab ordering weight (optional,
 *   defaults to 10).
 *
 * Example submodule route definition:
 * @code
 * my_submodule.settings:
 *   path: '/admin/config/combi_field/my-submodule'
 *   defaults:
 *     _form: '\Drupal\my_submodule\Form\MySubmoduleSettingsForm'
 *     _title: 'My Submodule'
 *   requirements:
 *     _permission: 'administer combined_fields'
 *   options:
 *     _combi_grp_settings_tab: 'My Submodule'
 *     _combi_grp_settings_weight: 20
 * @endcode
 *
 * @see \Drupal\Core\Menu\LocalTaskDefault
 * @see \Drupal\Core\Plugin\Discovery\ContainerDeriverInterface
 * @see \Drupal\combi_grp\Form\CombiGrpAdminConfigFormBase
 */
final class CombiGrpAdminConfigTaskDeriver extends DeriverBase implements ContainerDeriverInterface {

  /**
   * Constructs a CombiGrpAdminConfigTaskDeriver object.
   *
   * @param \Drupal\Core\Routing\RouteProviderInterface $routeProvider
   *   The route provider service used to query compiled routes matching the
   *   '/admin/config/combi_field' path prefix.
   */
  public function __construct(
    protected RouteProviderInterface $routeProvider,
  ) {}

  /**
   * {@inheritdoc}
   *
   * Plugin derivers are not autowired services in Drupal; implementing
   * ContainerDeriverInterface allows Drupal's LocalTaskManager to inject the
   * 'router.route_provider' service when building menu derivatives.
   */
  public static function create(ContainerInterface $container, $base_plugin_id): static {
    return new static(
      $container->get('router.route_provider'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * Uses getRoutesByPattern('/admin/config/combi_field') to run a targeted SQL
   * prefix query against the router table rather than loading every route on
   * the site via getAllRoutes(). Each matching route that declares the
   * '_combi_grp_settings_tab' option becomes a secondary local task attached
   * to 'combi_field.settings'.
   */
  public function getDerivativeDefinitions($base_plugin_definition): array {
    $routes = $this->routeProvider->getRoutesByPattern('/admin/config/combi_field');

    foreach ($routes as $routeName => $route) {
      $tabTitle = $route->getOption('_combi_grp_settings_tab');
      if (!$tabTitle) {
        continue;
      }

      $this->derivatives[$routeName] = [
        'title' => $tabTitle,
        'route_name' => $routeName,
        'base_route' => 'combi_field.settings',
        'weight' => (int) ($route->getOption('_combi_grp_settings_weight') ?? 10),
      ] + $base_plugin_definition;
    }

    return $this->derivatives;
  }

}
