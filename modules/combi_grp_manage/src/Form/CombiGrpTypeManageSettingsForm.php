<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 *
 */
final class CombiGrpTypeManageSettingsForm extends ConfigFormBase {

  /**
   *
   */
  protected function getEditableConfigNames(): array {
    return ['combi_grp.settings'];
  }

  /**
   *
   */
  public function getFormId(): string {
    return 'combi_grp_manage_settings_form';
  }

  /**
   *
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('combi_grp.settings');

    $form['max_nested_groups'] = [
      '#type' => 'number',
      '#title' => new TranslatableMarkup('Maximum nested groups'),
      '#description' => new TranslatableMarkup('The maximum nesting depth (levels) allowed within a Combi Group. Set to 0 for unlimited.'),
      '#default_value' => $config->get('max_nested_groups') ?? 5,
      '#min' => 0,
      '#required' => TRUE,
    ];

    $form['max_fields_per_group'] = [
      '#type' => 'number',
      '#title' => new TranslatableMarkup('Maximum of fields per group'),
      '#description' => new TranslatableMarkup('The maximum number of custom fields that can be attached to a single Combi Group Type bundle. Set to 0 for unlimited.'),
      '#default_value' => $config->get('max_fields_per_group') ?? 20,
      '#min' => 0,
      '#required' => TRUE,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   *
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('combi_grp.settings')
      ->set('max_nested_groups', (int) $form_state->getValue('max_nested_groups'))
      ->set('max_fields_per_group', (int) $form_state->getValue('max_fields_per_group'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
