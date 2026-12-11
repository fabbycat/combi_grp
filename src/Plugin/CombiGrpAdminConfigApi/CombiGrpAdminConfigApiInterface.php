<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\CombiGrpAdminConfigApi;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\Core\Form\FormStateInterface;

/**
 * Defines the interface for settings section plugins injected into admin forms.
 */
interface CombiGrpAdminConfigApiInterface extends PluginInspectionInterface {

  /**
   * Builds the form elements for this settings section.
   */
  public function buildSectionForm(array $form, FormStateInterface $form_state): array;

  /**
   * Validates the form elements for this settings section.
   */
  public function validateSectionForm(array &$form, FormStateInterface $form_state): void;

  /**
   * Persists configuration values submitted for this settings section.
   */
  public function submitSectionForm(array &$form, FormStateInterface $form_state): void;

}
