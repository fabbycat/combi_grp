<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\CombiGrpAdminConfig;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\Core\Form\FormStateInterface;

/**
 * Defines the contract for admin configuration section plugins.
 *
 * Plugins implementing this interface are discovered by
 * CombiGrpAdminConfigManager via the #[CombiGrpAdminConfig] attribute and
 * automatically embedded inside collapsible <details> wrappers on the target
 * configuration form specified by 'target_form'.
 *
 * @see \Drupal\combi_grp\Attribute\CombiGrpAdminConfig
 * @see \Drupal\combi_grp\Plugin\CombiGrpAdminConfig\CombiGrpAdminConfigBase
 * @see \Drupal\combi_grp\Form\CombiGrpAdminConfigFormBase
 */
interface CombiGrpAdminConfigInterface extends PluginInspectionInterface {

  /**
   * Builds the renderable form elements for this configuration section.
   *
   * CombiGrpAdminConfigFormBase passes the section's pre-configured
   * <details> wrapper (with '#tree' => TRUE) as $form, so submitted values
   * are automatically nested under ['sections', $pluginId, ...].
   *
   * @param array<string, mixed> $form
   *   The <details> container render array prepared for this plugin section.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the parent configuration form.
   *
   * @return array<string, mixed>
   *   The populated <details> render array containing this section's fields.
   */
  public function buildSectionForm(array $form, FormStateInterface $form_state): array;

  /**
   * Validates user-submitted values for this configuration section.
   *
   * Read submitted values using $form_state->getValue(['sections',
   * $this->getPluginId(), 'field_name']) and report errors via
   * $form_state->setErrorByName().
   *
   * @param array<string, mixed> $form
   *   The complete parent configuration form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the parent configuration form.
   */
  public function validateSectionForm(array &$form, FormStateInterface $form_state): void;

  /**
   * Persists submitted configuration values for this section.
   *
   * Submodules should save values into their own configuration object (e.g.
   * \Drupal::configFactory()->getEditable('my_submodule.settings')) rather than
   * mutating the parent form's config object.
   *
   * @param array<string, mixed> $form
   *   The complete parent configuration form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the parent configuration form.
   */
  public function submitSectionForm(array &$form, FormStateInterface $form_state): void;

}
