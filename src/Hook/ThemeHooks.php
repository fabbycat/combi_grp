<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Attribute-based theme hook implementations for Combi Group.
 *
 * In Drupal 11/12, procedural hook functions in '.module' files are replaced
 * by object-oriented classes inside 'src/Hook/' using PHP 8 #[Hook]
 * attributes. Drupal's HookCollectorPass automatically discovers and
 * registers this class during container compilation without requiring a
 * '.module' file or manual service registration.
 *
 * @see \Drupal\Core\Hook\Attribute\Hook
 * @see \Drupal\combi_grp\Form\CombiGrpAdminConfigFormBase
 */
final class ThemeHooks {

  /**
   * Registers Twig theme definitions for Combi Group forms and UI components.
   *
   * Defines the 'combi_grp_admin_config_page' theme hook used by
   * CombiGrpAdminConfigFormBase:
   * - 'render element' => 'form': Passes the entire form render array into the
   *   Twig template under the 'form' variable (including '#page_summary' and
   *   injected plugin sections).
   * - 'template' => 'combi-grp-admin-config-page': Maps the hook to
   *   'templates/combi-grp-admin-config-page.html.twig'.
   *
   * @return array<string, array<string, mixed>>
   *   An associative array of theme hook definitions keyed by theme hook name.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'combi_grp_admin_config_page' => [
        'render element' => 'form',
        'template' => 'combi-grp-admin-config-page',
      ],
    ];
  }

}
