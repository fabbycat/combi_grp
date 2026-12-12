<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\CombiGrpAdminConfig;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\PluginBase;

/**
 * Provides a base class for CombiGrpAdminConfig section plugins.
 *
 * Submodules extending this class only need to implement buildSectionForm()
 * and submitSectionForm() to inject custom settings into an existing admin
 * form (such as 'combi_field_settings' or 'combi_field_bundles_settings_form').
 *
 * Extending PluginBase automatically supplies standard Drupal plugin helper
 * methods including getPluginId(), getPluginDefinition(), and t() via
 * StringTranslationTrait. A no-op default implementation of
 * validateSectionForm() is provided for sections that only rely on standard
 * Form API element validation (such as '#required' or '#min'/'#max').
 *
 * @see \Drupal\combi_grp\Attribute\CombiGrpAdminConfig
 * @see \Drupal\combi_grp\Plugin\CombiGrpAdminConfig\CombiGrpAdminConfigInterface
 * @see \Drupal\combi_grp\Plugin\CombiGrpAdminConfigManager
 * @see \Drupal\combi_grp\Form\CombiGrpAdminConfigFormBase
 */
abstract class CombiGrpAdminConfigBase extends PluginBase implements CombiGrpAdminConfigInterface {

  /**
   * {@inheritdoc}
   *
   * Provides an empty default implementation so subclasses without custom
   * cross-field validation rules do not have to declare an empty method.
   */
  public function validateSectionForm(array &$form, FormStateInterface $form_state): void {}

}
