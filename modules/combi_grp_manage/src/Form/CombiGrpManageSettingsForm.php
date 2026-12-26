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
    $form['limits'] = $this->buildLimitsSection();
    $form['defaults'] = $this->buildDefaultsSection();
    $form['icons'] = $this->buildIconsSection();

    return parent::buildForm($form, $form_state);
  }

  /**
   *
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    $icons = (array) $form_state->getValue('icons');
    if (empty($icons['enabled'])) {
      return;
    }

    if (trim((string) ($icons['upload_directory'] ?? '')) === '') {
      $form_state->setErrorByName('icons][upload_directory', new TranslatableMarkup('An icon storage path is required when icons are enabled.'));
    }
    if (empty($icons['allowed_extensions'])) {
      $form_state->setErrorByName('icons][allowed_extensions', new TranslatableMarkup('Select at least one allowed image type.'));
    }
  }

  /**
   *
   */
  protected function saveConfiguration(array $form, FormStateInterface $form_state): void {
    if (!isset($form['#form_id'])) {
      return;
    }

    $icons = (array) $form_state->getValue('icons');
    $dimensions = (array) ($icons['dimensions'] ?? []);

    $this->config($this->getPrimaryConfigName())
      ->set('max_nested_groups', (int) $form_state->getValue('max_nested_groups'))
      ->set('max_fields_per_group', (int) $form_state->getValue('max_fields_per_group'))
      ->set('default_cardinality', (int) $form_state->getValue('default_cardinality'))
      ->set('strict_quota_enforcement', (bool) $form_state->getValue('strict_quota_enforcement'))
      ->set('icons', [
        'enabled' => (bool) ($icons['enabled'] ?? FALSE),
        'upload_directory' => trim((string) ($icons['upload_directory'] ?? 'public://combi-grp-icons')),
        'filename_prefix' => (string) ($icons['filename_prefix'] ?? ''),
        'filename_suffix' => (string) ($icons['filename_suffix'] ?? ''),
        'allowed_extensions' => array_values((array) ($icons['allowed_extensions'] ?? [])),
        'max_width' => (int) ($dimensions['max_width'] ?? 64),
        'max_height' => (int) ($dimensions['max_height'] ?? 64),
      ])
      ->save();
  }

  /**
   *
   */
  private function buildLimitsSection(): array {
    $section = $this->buildDetailsGroup(new TranslatableMarkup('Hierarchy & field limits'));
    $section['max_nested_groups'] = $this->buildLimitElement(
      new TranslatableMarkup('Maximum nested subgroup depth'),
      new TranslatableMarkup('Maximum depth of nested subgroups inside a combi group (0 = unlimited).'),
      $this->combiGrpSettings->getMaxNestedGroups(),
    );
    $section['max_fields_per_group'] = $this->buildLimitElement(
      new TranslatableMarkup('Maximum fields per group'),
      new TranslatableMarkup('Maximum number of fields allowed inside a group or subgroup (0 = unlimited).'),
      $this->combiGrpSettings->getMaxFieldsPerGroup(),
    );

    return $section;
  }

  /**
   *
   */
  private function buildDefaultsSection(): array {
    $section = $this->buildDetailsGroup(new TranslatableMarkup('Subgroup defaults & enforcement'));
    $section['default_cardinality'] = [
      '#type' => 'number',
      '#title' => new TranslatableMarkup('Default subgroup cardinality'),
      '#description' => new TranslatableMarkup('Default allowed instances when creating a new subgroup (-1 = unlimited).'),
      '#default_value' => $this->combiGrpSettings->getDefaultCardinality(),
      '#min' => -1,
      '#step' => 1,
      '#required' => TRUE,
    ];
    $section['strict_quota_enforcement'] = [
      '#type' => 'checkbox',
      '#title' => new TranslatableMarkup('Strictly enforce limits in Field UI forms'),
      '#description' => new TranslatableMarkup('Prevent site builders from adding subgroups or fields beyond the configured limits.'),
      '#default_value' => $this->combiGrpSettings->isStrictQuotaEnforcement(),
    ];

    return $section;
  }

  /**
   *
   */
  private function buildIconsSection(): array {
    $visibleState = ['visible' => [':input[name="icons[enabled]"]' => ['checked' => TRUE]]];
    $section = $this->buildDetailsGroup(new TranslatableMarkup('Icons'), ['#tree' => TRUE]);

    $section['enabled'] = [
      '#type' => 'checkbox',
      '#title' => new TranslatableMarkup('Allow icons on combi group bundles'),
      '#description' => new TranslatableMarkup('Enable selecting a Media icon when creating or editing a combi group.'),
      '#default_value' => $this->combiGrpSettings->areIconsEnabled(),
    ];

    $section += $this->buildIconFileSettings($visibleState);
    $section['dimensions'] = $this->buildDimensionPair(
      $this->combiGrpSettings->getIconMaxWidth(),
      $this->combiGrpSettings->getIconMaxHeight(),
      $visibleState,
    );

    return $section;
  }

  /**
   *
   */
  private function buildIconFileSettings(array $visibleState): array {
    return [
      'upload_directory' => [
        '#type' => 'textfield',
        '#title' => new TranslatableMarkup('Icon storage path'),
        '#description' => new TranslatableMarkup('Stream wrapper directory where normalized icon files will be saved (e.g. <code>public://combi-grp-icons</code>).'),
        '#default_value' => $this->combiGrpSettings->getIconUploadDirectory(),
        '#states' => $visibleState,
      ],
      ...$this->buildIconNamingSettings($visibleState),
      'allowed_extensions' => [
        '#type' => 'select',
        '#title' => new TranslatableMarkup('Allowed image types'),
        '#description' => new TranslatableMarkup('Formats detected from the active image toolkit (plus SVG).'),
        '#options' => $this->combiGrpSettings->getAvailableToolkitIconExtensions(),
        '#multiple' => TRUE,
        '#default_value' => $this->combiGrpSettings->getAllowedIconExtensions(),
        '#states' => $visibleState,
      ],
    ];
  }

  /**
   *
   */
  private function buildIconNamingSettings(array $visibleState): array {
    return [
      'filename_prefix' => [
        '#type' => 'textfield',
        '#title' => new TranslatableMarkup('Icon filename prefix'),
        '#description' => new TranslatableMarkup('Optional prefix prepended to saved icon filenames (e.g. <code>combi_</code>).'),
        '#default_value' => $this->combiGrpSettings->getIconFilenamePrefix(),
        '#maxlength' => 64,
        '#states' => $visibleState,
      ],
      'filename_suffix' => [
        '#type' => 'textfield',
        '#title' => new TranslatableMarkup('Icon filename suffix'),
        '#description' => new TranslatableMarkup('Optional suffix appended before the file extension (e.g. <code>_icon</code>).'),
        '#default_value' => $this->combiGrpSettings->getIconFilenameSuffix(),
        '#maxlength' => 64,
        '#states' => $visibleState,
      ],
    ];
  }

}
