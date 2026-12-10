<?php

declare(strict_types=1);

namespace Drupal\combi_field\Form;

use Drupal\combi_field\CombiFieldTypeInterface;
use Drupal\combi_grp\CombiGrpFieldTreeManagerInterface;
use Drupal\Core\Field\FormatterPluginManager;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures front-end display formatters and labels for Combi field subfields.
 */
final class CombiFieldDisplayForm extends FormBase {

  public function __construct(
    protected CombiGrpFieldTreeManagerInterface $treeManager,
    protected FormatterPluginManager $formatterManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('combi_grp.tree_manager'),
      $container->get('plugin.manager.field.formatter'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'combi_field_manage_display_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?CombiFieldTypeInterface $combi_field_type = NULL): array {
    if (!$combi_field_type) {
      return $form;
    }

    $form_state->set('combi_field_type', $combi_field_type);
    $editingField = $form_state->get('plugin_settings_edit');

    if (!$form_state->has('formatter_settings_map')) {
      $settingsMap = [];
      foreach ($combi_field_type->getSubfields() as $name => $subfield) {
        $settingsMap[$name] = $subfield['formatter_settings'] ?? [];
      }
      $form_state->set('formatter_settings_map', $settingsMap);
    }
    $settingsMap = $form_state->get('formatter_settings_map');

    $subfields = $combi_field_type->getSubfields();
    uasort($subfields, static fn(array $a, array $b): int => ($a['display_weight'] ?? $a['weight'] ?? 0) <=> ($b['display_weight'] ?? $b['weight'] ?? 0));

    $form['#prefix'] = '<div id="combi-field-display-wrapper">';
    $form['#suffix'] = '</div>';

    $form['fields'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Field'),
        $this->t('Weight'),
        $this->t('Label'),
        $this->t('Format'),
        ['data' => $this->t('Settings'), 'colspan' => 2],
      ],
      '#tabledrag' => [[
        'action' => 'order',
        'relationship' => 'sibling',
        'group' => 'display-weight',
      ]],
      '#empty' => $this->t('No fields configured yet.'),
    ];

    foreach ($subfields as $name => $subfield) {
      $formatterOptions = $this->formatterManager->getOptions($subfield['type']) + [
        'hidden' => $this->t('- Hidden -'),
      ];
      $selectedFormatter = $form_state->getValue(['fields', $name, 'formatter_type'])
        ?? $subfield['formatter_type']
        ?? array_key_first($formatterOptions);

      if ($selectedFormatter !== ($subfield['formatter_type'] ?? '') && !$form_state->get("formatter_changed_$name")) {
        $settingsMap[$name] = $selectedFormatter !== 'hidden'
          ? $this->formatterManager->getDefaultSettings($selectedFormatter)
          : [];
        $form_state->set('formatter_settings_map', $settingsMap);
      }

      $hasSettings = FALSE;
      $settingsForm = [];
      $formatter = NULL;

      if ($selectedFormatter !== 'hidden' && $this->formatterManager->hasDefinition($selectedFormatter)) {
        $subDef = $this->treeManager->createInMemoryFieldConfig($name, $subfield);
        $formatter = $this->formatterManager->createInstance($selectedFormatter, [
          'field_definition' => $subDef,
          'settings' => $settingsMap[$name] ?? [],
          'label' => $subfield['label_display'] ?? 'above',
          'view_mode' => 'default',
          'third_party_settings' => [],
        ]);
        $settingsForm = $formatter->settingsForm([], $form_state);
        $hasSettings = !empty($settingsForm);
      }

      $form['fields'][$name]['#attributes']['class'][] = 'draggable';
      $form['fields'][$name]['label'] = ['#plain_text' => $subfield['label']];

      $form['fields'][$name]['weight'] = [
        '#type' => 'weight',
        '#title' => $this->t('Weight for @title', ['@title' => $subfield['label']]),
        '#title_display' => 'invisible',
        '#default_value' => $subfield['display_weight'] ?? $subfield['weight'] ?? 0,
        '#attributes' => ['class' => ['display-weight']],
      ];

      $form['fields'][$name]['label_display'] = [
        '#type' => 'select',
        '#title' => $this->t('Label display for @title', ['@title' => $subfield['label']]),
        '#title_display' => 'invisible',
        '#options' => [
          'above' => $this->t('Above'),
          'inline' => $this->t('Inline'),
          'hidden' => $this->t('- Hidden -'),
          'visually_hidden' => $this->t('- Visually hidden -'),
        ],
        '#default_value' => $subfield['label_display'] ?? 'above',
      ];

      $form['fields'][$name]['formatter_type'] = [
        '#type' => 'select',
        '#title' => $this->t('Formatter for @title', ['@title' => $subfield['label']]),
        '#title_display' => 'invisible',
        '#options' => $formatterOptions,
        '#default_value' => $selectedFormatter,
        '#ajax' => [
          'callback' => '::ajaxRefresh',
          'wrapper' => 'combi-field-display-wrapper',
        ],
      ];

      if ($editingField === $name && $hasSettings) {
        $form['fields'][$name]['settings_summary'] = [
          '#type' => 'container',
          '#attributes' => ['class' => ['field-plugin-settings-edit-form']],
          'settings' => $settingsForm,
          'actions' => [
            '#type' => 'actions',
            'save_settings' => [
              '#type' => 'submit',
              '#name' => 'save_settings_' . $name,
              '#value' => $this->t('Update'),
              '#subfield_name' => $name,
              '#submit' => ['::savePluginSettings'],
              '#ajax' => [
                'callback' => '::ajaxRefresh',
                'wrapper' => 'combi-field-display-wrapper',
              ],
            ],
            'cancel_settings' => [
              '#type' => 'submit',
              '#name' => 'cancel_settings_' . $name,
              '#value' => $this->t('Cancel'),
              '#limit_validation_errors' => [],
              '#submit' => ['::cancelPluginSettings'],
              '#ajax' => [
                'callback' => '::ajaxRefresh',
                'wrapper' => 'combi-field-display-wrapper',
              ],
            ],
          ],
        ];
        $form['fields'][$name]['settings_edit'] = ['#markup' => ''];
      }
      else {
        $summary = ($hasSettings && $formatter) ? $formatter->settingsSummary() : [];
        $form['fields'][$name]['settings_summary'] = $summary
          ? ['#theme' => 'item_list', '#items' => $summary]
          : ['#markup' => ''];

        $form['fields'][$name]['settings_edit'] = $hasSettings ? [
          '#type' => 'image_button',
          '#name' => 'edit_settings_' . $name,
          '#src' => 'core/misc/icons/787878/cog.svg',
          '#alt' => $this->t('Edit formatter settings for @label', ['@label' => $subfield['label']]),
          '#subfield_name' => $name,
          '#limit_validation_errors' => [],
          '#submit' => ['::openPluginSettings'],
          '#ajax' => [
            'callback' => '::ajaxRefresh',
            'wrapper' => 'combi-field-display-wrapper',
          ],
        ] : ['#markup' => ''];
      }
    }

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   *
   */
  public function openPluginSettings(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    $form_state->set('plugin_settings_edit', $trigger['#subfield_name']);
    $form_state->setRebuild();
  }

  /**
   *
   */
  public function savePluginSettings(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    $name = $trigger['#subfield_name'];

    $submittedSettings = $form_state->getValue(['fields', $name, 'settings_summary', 'settings']) ?? [];
    $settingsMap = $form_state->get('formatter_settings_map');
    $settingsMap[$name] = $submittedSettings;

    $form_state->set('formatter_settings_map', $settingsMap);
    $form_state->set("formatter_changed_$name", TRUE);
    $form_state->set('plugin_settings_edit', NULL);
    $form_state->setRebuild();
  }

  /**
   *
   */
  public function cancelPluginSettings(array &$form, FormStateInterface $form_state): void {
    $form_state->set('plugin_settings_edit', NULL);
    $form_state->setRebuild();
  }

  /**
   *
   */
  public function ajaxRefresh(array &$form, FormStateInterface $form_state): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    /** @var \Drupal\combi_field\CombiFieldTypeInterface $combiType */
    $combiType = $form_state->get('combi_field_type');
    $settingsMap = $form_state->get('formatter_settings_map') ?? [];
    $rows = $form_state->getValue('fields') ?? [];

    if (is_array($rows)) {
      foreach ($rows as $name => $row) {
        if ($subfield = $combiType->getSubfield($name)) {
          $subfield['display_weight'] = (int) ($row['weight'] ?? $subfield['weight'] ?? 0);
          $subfield['label_display'] = (string) ($row['label_display'] ?? 'above');
          $subfield['formatter_type'] = (string) ($row['formatter_type'] ?? $subfield['formatter_type']);
          $subfield['formatter_settings'] = $settingsMap[$name] ?? ($subfield['formatter_settings'] ?? []);
          $combiType->setSubfield($name, $subfield);
        }
      }
      $combiType->save();
    }

    $this->messenger()->addStatus($this->t('Your settings have been saved.'));
  }

}
