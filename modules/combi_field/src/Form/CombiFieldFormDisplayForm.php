<?php

declare(strict_types=1);

namespace Drupal\combi_field\Form;

use Drupal\combi_field\CombiFieldTypeInterface;
use Drupal\combi_grp\CombiGrpFieldTreeManagerInterface;
use Drupal\Core\Field\WidgetPluginManager;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures form widgets and widget settings for Combi field subfields.
 */
final class CombiFieldFormDisplayForm extends FormBase {

  public function __construct(
    protected CombiGrpFieldTreeManagerInterface $treeManager,
    protected WidgetPluginManager $widgetManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('combi_grp.tree_manager'),
      $container->get('plugin.manager.field.widget'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'combi_field_manage_form_display';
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

    if (!$form_state->has('widget_settings_map')) {
      $settingsMap = [];
      foreach ($combi_field_type->getSubfields() as $name => $subfield) {
        $settingsMap[$name] = $subfield['widget_settings'] ?? [];
      }
      $form_state->set('widget_settings_map', $settingsMap);
    }
    $settingsMap = $form_state->get('widget_settings_map');

    $subfields = $combi_field_type->getSubfields();
    uasort($subfields, static fn(array $a, array $b): int => ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0));

    $form['#prefix'] = '<div id="combi-field-form-display-wrapper">';
    $form['#suffix'] = '</div>';

    $form['fields'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Field'),
        $this->t('Machine name'),
        $this->t('Weight'),
        $this->t('Widget'),
        ['data' => $this->t('Settings'), 'colspan' => 2],
      ],
      '#tabledrag' => [[
        'action' => 'order',
        'relationship' => 'sibling',
        'group' => 'field-weight',
      ]],
      '#empty' => $this->t('No fields configured yet.'),
    ];

    foreach ($subfields as $name => $subfield) {
      $widgetOptions = $this->widgetManager->getOptions($subfield['type']);
      $selectedWidget = $form_state->getValue(['fields', $name, 'widget_type'])
        ?? $subfield['widget_type']
        ?? array_key_first($widgetOptions);

      if ($selectedWidget !== ($subfield['widget_type'] ?? '') && !$form_state->get("widget_changed_$name")) {
        $settingsMap[$name] = $this->widgetManager->getDefaultSettings($selectedWidget);
        $form_state->set('widget_settings_map', $settingsMap);
      }

      $subDef = $this->treeManager->createInMemoryFieldConfig($name, $subfield);
      $widget = $this->widgetManager->createInstance($selectedWidget, [
        'field_definition' => $subDef,
        'settings' => $settingsMap[$name] ?? [],
        'third_party_settings' => [],
      ]);

      $settingsForm = $widget->settingsForm([], $form_state);
      $hasSettings = !empty($settingsForm);

      $form['fields'][$name]['#attributes']['class'][] = 'draggable';
      $form['fields'][$name]['label'] = ['#plain_text' => $subfield['label']];
      $form['fields'][$name]['name'] = ['#plain_text' => $name];

      $form['fields'][$name]['weight'] = [
        '#type' => 'weight',
        '#title' => $this->t('Weight for @title', ['@title' => $subfield['label']]),
        '#title_display' => 'invisible',
        '#default_value' => $subfield['weight'] ?? 0,
        '#attributes' => ['class' => ['field-weight']],
      ];

      $form['fields'][$name]['widget_type'] = [
        '#type' => 'select',
        '#title' => $this->t('Widget for @title', ['@title' => $subfield['label']]),
        '#title_display' => 'invisible',
        '#options' => $widgetOptions,
        '#default_value' => $selectedWidget,
        '#ajax' => [
          'callback' => '::ajaxRefresh',
          'wrapper' => 'combi-field-form-display-wrapper',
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
                'wrapper' => 'combi-field-form-display-wrapper',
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
                'wrapper' => 'combi-field-form-display-wrapper',
              ],
            ],
          ],
        ];
        $form['fields'][$name]['settings_edit'] = ['#markup' => ''];
      }
      else {
        $summary = $hasSettings ? $widget->settingsSummary() : [];
        $form['fields'][$name]['settings_summary'] = $summary
          ? ['#theme' => 'item_list', '#items' => $summary]
          : ['#markup' => ''];

        $form['fields'][$name]['settings_edit'] = $hasSettings ? [
          '#type' => 'image_button',
          '#name' => 'edit_settings_' . $name,
          '#src' => 'core/misc/icons/787878/cog.svg',
          '#alt' => $this->t('Edit widget settings for @label', ['@label' => $subfield['label']]),
          '#subfield_name' => $name,
          '#limit_validation_errors' => [],
          '#submit' => ['::openPluginSettings'],
          '#ajax' => [
            'callback' => '::ajaxRefresh',
            'wrapper' => 'combi-field-form-display-wrapper',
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
    $settingsMap = $form_state->get('widget_settings_map');
    $settingsMap[$name] = $submittedSettings;

    $form_state->set('widget_settings_map', $settingsMap);
    $form_state->set("widget_changed_$name", TRUE);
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
    $settingsMap = $form_state->get('widget_settings_map') ?? [];
    $rows = $form_state->getValue('fields') ?? [];

    if (is_array($rows)) {
      foreach ($rows as $name => $row) {
        if ($subfield = $combiType->getSubfield($name)) {
          $subfield['weight'] = (int) ($row['weight'] ?? $subfield['weight']);
          $subfield['widget_type'] = (string) ($row['widget_type'] ?? $subfield['widget_type']);
          $subfield['widget_settings'] = $settingsMap[$name] ?? ($subfield['widget_settings'] ?? []);
          $combiType->setSubfield($name, $subfield);
        }
      }
      $combiType->save();
    }

    $this->messenger()->addStatus($this->t('Your settings have been saved.'));
  }

}
