<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\combi_grp\Form\CombiGrpSettingsFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 *
 */
final class CombiGrpManageSettingsForm extends CombiGrpSettingsFormBase {

  /**
   *
   */
  public function getFormId(): string {
    return 'combi_grp_manage_settings_form';
  }

  /**
   *
   */
  protected function getPrimaryConfigName(): string {
    return CombiGrpSettingsInterface::CONFIG_NAME;
  }

  /**
   *
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['limits'] = [
      '#type' => 'details',
      '#title' => new TranslatableMarkup('Hierarchy & field limits'),
      '#open' => TRUE,
    ];

    $form['limits']['max_nested_groups'] = $this->buildLimitElement(
      title: new TranslatableMarkup('Maximum nested subgroup depth'),
      description: new TranslatableMarkup('Maximum depth of nested subgroups inside a combi group (0 = unlimited).'),
      defaultValue: $this->combiGrpSettings->getMaxNestedGroups(),
    );

    $form['limits']['max_fields_per_group'] = $this->buildLimitElement(
      title: new TranslatableMarkup('Maximum fields per group'),
      description: new TranslatableMarkup('Maximum number of fields allowed inside a group or subgroup (0 = unlimited).'),
      defaultValue: $this->combiGrpSettings->getMaxFieldsPerGroup(),
    );

    $form['defaults'] = [
      '#type' => 'details',
      '#title' => new TranslatableMarkup('Subgroup defaults & enforcement'),
      '#open' => TRUE,
    ];

    $form['defaults']['default_cardinality'] = [
      '#type' => 'number',
      '#title' => new TranslatableMarkup('Default subgroup cardinality'),
      '#description' => new TranslatableMarkup('Default allowed instances when creating a new subgroup (-1 = unlimited).'),
      '#default_value' => $this->combiGrpSettings->getDefaultCardinality(),
      '#min' => -1,
      '#step' => 1,
      '#required' => TRUE,
    ];

    $form['defaults']['strict_quota_enforcement'] = [
      '#type' => 'checkbox',
      '#title' => new TranslatableMarkup('Strictly enforce limits in Field UI forms'),
      '#description' => new TranslatableMarkup('Prevent site builders from adding subgroups or fields beyond the configured limits.'),
      '#default_value' => $this->combiGrpSettings->isStrictQuotaEnforcement(),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   *
   */
  protected function saveConfiguration(array $form, FormStateInterface $form_state): void {
    $this->config($this->getPrimaryConfigName())
      ->set('max_nested_groups', (int) $form_state->getValue('max_nested_groups'))
      ->set('max_fields_per_group', (int) $form_state->getValue('max_fields_per_group'))
      ->set('default_cardinality', (int) $form_state->getValue('default_cardinality'))
      ->set('strict_quota_enforcement', (bool) $form_state->getValue('strict_quota_enforcement'))
      ->save();
  }

}
