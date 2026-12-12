<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a CombiGrpAdminConfig attribute for extending admin settings pages.
 *
 * Submodules place this PHP 8 attribute on plugin classes inside their
 * 'Plugin/CombiGrpAdminConfig' namespace to inject custom fields and
 * collapsible <details> sections into any configuration form that extends
 * CombiGrpAdminConfigFormBase (such as 'combi_field_settings' or
 * 'combi_field_bundles_settings_form').
 *
 * Example usage on a submodule plugin class:
 * @code
 * #[CombiGrpAdminConfig(
 *   id: 'my_submodule_options',
 *   target_form: 'combi_field_settings',
 *   title: new TranslatableMarkup('My Submodule Options'),
 *   description: new TranslatableMarkup('Configure submodule behaviour.'),
 *   weight: 10,
 * )]
 * @endcode
 *
 * @see \Drupal\combi_grp\Plugin\CombiGrpAdminConfig\CombiGrpAdminConfigInterface
 * @see \Drupal\combi_grp\Plugin\CombiGrpAdminConfigManager
 * @see \Drupal\combi_grp\Form\CombiGrpAdminConfigFormBase
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class CombiGrpAdminConfig extends Plugin {

  /**
   * Constructs a CombiGrpAdminConfig attribute.
   *
   * @param string $id
   *   The unique machine name for this admin config section plugin (e.g.
   *   'combi_field_contrib_options').
   * @param string $target_form
   *   The exact form ID (returned by getFormId()) of the configuration form
   *   into which this section should be injected (e.g.
   *   'combi_field_settings').
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $title
   *   The human-readable heading displayed on the collapsible <details>
   *   wrapper rendered inside the target form.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $description
   *   (optional) Help text rendered inside the <details> wrapper above the
   *   section's form elements. Defaults to NULL.
   * @param int $weight
   *   (optional) Sort order controlling where this section appears relative
   *   to other injected sections on the same form. Lower weights render first.
   *   Defaults to 0.
   * @param string|null $deriver
   *   (optional) Fully qualified class name of a plugin deriver if this
   *   plugin dynamically generates multiple section derivatives. Defaults to
   *   NULL.
   */
  public function __construct(
    public readonly string $id,
    public readonly string $target_form,
    public readonly TranslatableMarkup $title,
    public readonly ?TranslatableMarkup $description = NULL,
    public readonly int $weight = 0,
    public readonly ?string $deriver = NULL,
  ) {}

}
