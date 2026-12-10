<?php

declare(strict_types=1);

namespace Drupal\combi_field\Form;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures allowed subfield types for Combi Fields.
 */
final class CombiFieldSettingsForm extends ConfigFormBase {

  public function __construct(
    protected FieldTypePluginManagerInterface $fieldTypeManager,
    protected ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('plugin.manager.field.field_type'),
      $container->get('module_handler'),
    );
  }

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
    return 'combi_field_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('combi_field.settings');
    $options = [];

    foreach ($this->fieldTypeManager->getDefinitions() as $plugin_id => $definition) {
      $plugin_id = (string) $plugin_id;
      // Exclude combi_field derivatives (governed by max_depth).
      if ($plugin_id === 'combi_field' || str_starts_with($plugin_id, 'combi_field:')) {
        continue;
      }
      $provider = $definition['provider'] ?? 'core';
      $options[$plugin_id] = $this->t('@label (<code>@id</code> — @provider)', [
        '@label' => $definition['label'],
        '@id' => $plugin_id,
        '@provider' => $provider,
      ]);
    }

    if ($this->moduleHandler->moduleExists('media')) {
      $options['media'] = $this->t('Media (<code>entity_reference:media</code> — media)');
    }

    asort($options);

    $form['allowed_field_types'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Allowed subfield types'),
      '#description' => $this->t('Select which core and contrib field types can be attached to Combi fields.'),
      '#options' => $options,
      '#default_value' => $config->get('allowed_field_types') ?? [],
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $selected = array_filter($form_state->getValue('allowed_field_types') ?? []);

    $this->config('combi_field.settings')
      ->set('allowed_field_types', $selected)
      ->save();

    parent::submitForm($form, $form_state);
  }

}
