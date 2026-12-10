<?php

declare(strict_types=1);

namespace Drupal\combi_field\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configures general settings for Combi Fields.
 */
final class CombiFieldGeneralSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['combi_field.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'combi_field_general_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('combi_field.settings');

    $form['max_depth'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum subgroup nesting depth'),
      '#description' => $this->t('Maximum levels of nested Combi fields allowed (e.g., 1 = top-level only with no child Combi fields, 3 = parent -> child -> grandchild). Set to 0 for unlimited depth.'),
      '#min' => 0,
      '#max' => 20,
      '#step' => 1,
      '#default_value' => $config->get('max_depth') ?? 3,
      '#required' => TRUE,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('combi_field.settings')
      ->set('max_depth', (int) $form_state->getValue('max_depth'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
