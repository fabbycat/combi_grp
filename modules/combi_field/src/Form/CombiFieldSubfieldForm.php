<?php

declare(strict_types=1);

namespace Drupal\combi_field\Form;

use Drupal\combi_field\CombiFieldManagerInterface;
use Drupal\combi_field\CombiFieldTypeInterface;
use Drupal\combi_grp\CombiGrpFieldWizardBuilderInterface;
use Drupal\combi_grp\CombiGrpFieldTreeManagerInterface;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\CloseModalDialogCommand;
use Drupal\Core\Ajax\RedirectCommand;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\Field\WidgetPluginManager;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\TypedData\TypedDataManagerInterface;
use Drupal\Core\Url;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Three-step modal wizard for adding and configuring Combi field subfields.
 */
final class CombiFieldSubfieldForm extends FormBase {

  use \Drupal\Core\DependencyInjection\DependencySerializationTrait;

  /**
   * The in-memory field configuration entity used for settings forms.
   *
   * @var \Drupal\field\Entity\FieldConfig|null
   */
  protected ?FieldConfig $fieldConfigEntity = NULL;

  public function __construct(
    protected CombiFieldManagerInterface $combiFieldManager,
    protected CombiGrpFieldTreeManagerInterface $treeManager,
    protected CombiGrpFieldWizardBuilderInterface $wizardBuilder,
    protected FieldTypePluginManagerInterface $fieldTypeManager,
    protected WidgetPluginManager $widgetManager,
    protected TypedDataManagerInterface $typedDataManager,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityTypeBundleInfoInterface $bundleInfo,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('combi_field.manager'),
      $container->get('combi_grp.tree_manager'),
      $container->get('combi_grp.wizard_builder'),
      $container->get('plugin.manager.field.field_type'),
      $container->get('plugin.manager.field.widget'),
      $container->get('typed_data_manager'),
      $container->get('entity_type.manager'),
      $container->get('entity_type.bundle.info'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'combi_field_subfield_form';
  }

  /**
   * Satisfies EntityReferenceItem::fieldSettingsForm() and contrib field forms.
   */
  public function getEntity(): FieldConfig {
    if ($this->fieldConfigEntity !== NULL) {
      return $this->fieldConfigEntity;
    }

    $storage = FieldStorageConfig::create([
      'field_name' => 'field_combi_preview',
      'entity_type' => 'node',
      'type' => 'entity_reference',
    ]);

    return FieldConfig::create([
      'field_storage' => $storage,
      'bundle' => 'page',
      'label' => 'Preview',
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(
    array $form,
    FormStateInterface $form_state,
    ?CombiFieldTypeInterface $combi_field_type = NULL,
    ?string $subfield = NULL,
  ): array {
    if (!$combi_field_type) {
      return $form;
    }

    $form_state->set('combi_field_type', $combi_field_type);
    $parentPath = (string) ($this->getRequest()->query->get('parent') ?? $form_state->get('parent_path') ?? '');
    $form_state->set('parent_path', $parentPath);
    $form['#id'] = 'combi-field-subfield-form';
    $form['#prefix'] = '<div id="combi-subfield-modal-wrapper">';
    $form['#suffix'] = '</div>';
    $form['#id'] = 'combi-field-subfield-form';
    $form['#attached']['library'][] = 'core/drupal.dialog.ajax';
    $form['#attached']['library'][] = 'field_ui/drupal.field_ui';
    $this->wizardBuilder->attachCategoryLibraries($form);

    $allowed = $this->combiFieldManager->getAllowedFieldTypes();
    $maxDepth = (int) ($this->config('combi_field.settings')->get('max_depth') ?? 3);
    $pathSegments = $parentPath === '' ? [] : explode('.', $parentPath);
    $ancestorDepth = $this->combiFieldManager->getAncestorDepth((string) $combi_field_type->id());
    $currentDepth = count($pathSegments) + 1 + $ancestorDepth;

    if ($currentDepth < $maxDepth) {
      $allowed['combi_group'] = [
        'id' => 'combi_group',
        'label' => $this->t('Subgroup'),
        'description' => $this->t('A nested group wrapper that holds child subfields.'),
        'category' => 'general',
      ];
    }

    $existing = NULL;
    if ($subfield !== NULL) {
      $existing = $this->findSubfieldAtPath($combi_field_type->getSubfields(), $parentPath, $subfield);
      if ($existing !== NULL) {
        $form_state->set('existing_subfield', $existing);
        if (!$form_state->has('step')) {
          $form_state->set('selected_field_type', $existing['type']);
          $form_state->set('subfield_label', $existing['label'] ?? $subfield);
          $form_state->set('subfield_name', $subfield);
          $form_state->set('step', ($existing['type'] ?? '') === 'combi_group' ? 2 : 3);
        }
      }
    }

    $step = (int) ($form_state->get('step') ?? 1);
    $form_state->set('step', $step);

    if ($step === 1) {
      $form['cards'] = $this->wizardBuilder->buildCategoryCards(
        $allowed,
        '::stepOneSubmit',
        '::ajaxRefreshModal',
        'combi-subfield-modal-wrapper'
      );
      return $form;
    }

    if ($step === 2) {
      return $this->buildStepTwoLabelAndType($form, $form_state, $allowed, $existing);
    }

    return $this->buildStepThreeSettings($form, $form_state, $allowed, $existing);
  }

  /**
   * STEP 2: Label, machine name, and radio options for the chosen category.
   */
  protected function buildStepTwoLabelAndType(array $form, FormStateInterface $form_state, array $allowed, ?array $existing = NULL): array {
    $selectedCategory = $form_state->get('selected_category');
    $selectedType = $existing['type'] ?? $form_state->get('selected_field_type');

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#required' => TRUE,
      '#maxlength' => 255,
      '#default_value' => $existing['label'] ?? ($form_state->get('subfield_label') ?? ''),
    ];

    $form['name'] = [
      '#type' => 'machine_name',
      '#title' => $this->t('Machine name'),
      '#required' => TRUE,
      '#maxlength' => 16,
      '#default_value' => $existing['name'] ?? ($form_state->get('subfield_name') ?? ''),
      '#machine_name' => [
        'exists' => [self::class, 'subfieldExists'],
        'source' => ['label'],
      ],

      '#disabled' => $existing !== NULL,
    ];

    if ($selectedCategory !== NULL && $existing === NULL) {
      $categoryTypes = array_filter(
        $allowed,
        static fn(array $def): bool => ($def['category'] ?? 'general') === $selectedCategory
      );

      $radioOptions = [];
      foreach ($categoryTypes as $id => $def) {
        $radioOptions[$id] = $def['label'];
      }

      $form['field_type'] = [
        '#type' => 'radios',
        '#title' => $this->t('Choose a field type'),
        '#options' => $radioOptions,
        '#default_value' => $selectedType ?? array_key_first($radioOptions),
        '#required' => TRUE,
      ];

      foreach ($categoryTypes as $id => $def) {
        if (!empty($def['description'])) {
          $desc = is_array($def['description'])
            ? implode(' ', array_map('strval', $def['description']))
            : (string) $def['description'];
          $form['field_type'][$id]['#description'] = $desc;
        }
      }
    }
    else {
      $typeLabel = $allowed[$selectedType]['label'] ?? $selectedType;
      $form['selected_type_info'] = [
        '#type' => 'item',
        '#title' => $this->t('Selected field type'),
        '#markup' => '<strong>' . $typeLabel . '</strong> (<code>' . $selectedType . '</code>)',
      ];
      $form['field_type'] = [
        '#type' => 'value',
        '#value' => $selectedType,
      ];
    }

    if ($selectedType === 'combi_group') {
      $form['cardinality'] = [
        '#type' => 'select',
        '#title' => $this->t('Allowed number of values'),
        '#options' => [
          1 => $this->t('Limited to 1'),
          -1 => $this->t('Unlimited'),
        ],
        '#default_value' => (int) ($existing['cardinality'] ?? 1),
      ];
    }

    $form['actions'] = ['#type' => 'actions'];
    if ($existing === NULL) {
      $form['actions']['back'] = [
        '#type' => 'submit',
        '#name' => 'step2_back',
        '#value' => $this->t('← Back'),
        '#limit_validation_errors' => [],
        '#submit' => ['::goToStepOne'],
        '#ajax' => [
          'callback' => '::ajaxRefreshModal',
          'wrapper' => 'combi-subfield-modal-wrapper',
        ],
      ];
    }
    $form['actions']['continue'] = [
      '#type' => 'submit',
      '#name' => 'step2_continue',
      '#value' => $selectedType === 'combi_group' ? $this->t('Save subgroup') : $this->t('Continue'),
      '#button_type' => 'primary',
      '#submit' => ['::stepTwoSubmit'],
      '#ajax' => [
        'callback' => $selectedType === 'combi_group' ? '::ajaxSubmitAndClose' : '::ajaxRefreshModal',
        'wrapper' => 'combi-subfield-modal-wrapper',
      ],
    ];

    return $form;
  }

  /**
   * STEP 3: Native storage settings, cardinality, help text, and field settings.
   */
  protected function buildStepThreeSettings(array $form, FormStateInterface $form_state, array $allowed, ?array $existing): array {
    $fieldType = $existing['type'] ?? (string) $form_state->get('selected_field_type');
    $label = $existing['label'] ?? (string) $form_state->get('subfield_label');
    $name = $existing['name'] ?? (string) $form_state->get('subfield_name');

    $presetStorageSettings = [];
    if ($fieldType === 'media') {
      $fieldType = 'entity_reference';
      $presetStorageSettings = ['target_type' => 'media'];
    }

    $definition = $allowed[$fieldType] ?? $this->fieldTypeManager->getDefinition($fieldType);
    $storageSettings = ($existing['storage_settings'] ?? []) + $presetStorageSettings + $this->fieldTypeManager->getDefaultStorageSettings($fieldType);
    $fieldSettings = ($existing['field_settings'] ?? []) + $this->fieldTypeManager->getDefaultFieldSettings($fieldType);

    $this->fieldConfigEntity = $this->treeManager->createInMemoryFieldConfig($name, [
      'label' => $label,
      'type' => $fieldType,
      'storage_settings' => $storageSettings,
      'field_settings' => $fieldSettings,
    ]);
    $dummyEntity = $this->createDummyEntity();
    /** @var \Drupal\Core\Field\FieldItemListInterface $subItems */
    $subItems = $this->typedDataManager->create(
      $this->fieldConfigEntity,
      $existing['default_value'] ?? [],
      $name,
      $dummyEntity->getTypedData()
    );
    if ($subItems->isEmpty()) {
      $subItems->appendItem();
    }
    /** @var \Drupal\Core\Field\FieldItemInterface $fieldItem */
    $fieldItem = $subItems->first();
    $form['storage_wrapper'] = [
      '#type' => 'details',
      '#title' => $this->t('Field storage settings'),
      '#open' => TRUE,
    ];
    $savedCardinality = (int) ($existing['cardinality'] ?? 1);
    $form['storage_wrapper']['cardinality_container'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['container-inline']],
    ];
    $form['storage_wrapper']['cardinality_container']['cardinality'] = [
      '#type' => 'select',
      '#title' => $this->t('Allowed number of values'),
      '#options' => [
        'number' => $this->t('Limited'),
        '-1' => $this->t('Unlimited'),
      ],
      '#default_value' => $savedCardinality === -1 ? '-1' : 'number',
    ];
    $form['storage_wrapper']['cardinality_container']['cardinality_number'] = [
      '#type' => 'number',
      '#title' => $this->t('Limit'),
      '#title_display' => 'invisible',
      '#min' => 1,
      '#default_value' => $savedCardinality > 0 ? $savedCardinality : 1,
      '#states' => [
        'visible' => [
          ':input[name="cardinality"]' => ['value' => 'number'],
        ],
      ],
    ];
    $hasData = FALSE;
    $nativeStorageForm = $fieldItem->storageSettingsForm($form, $form_state, $hasData);
    if (!empty($nativeStorageForm)) {
      $form['storage_wrapper']['storage_settings'] = [
        '#tree' => TRUE,
      ] + $nativeStorageForm;
    }
    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#default_value' => $label,
      '#required' => TRUE,
    ];
    $form['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Help text'),
      '#description' => $this->t('Instructions to present to the user below this field on the editing form.'),
      '#rows' => 3,
      '#default_value' => $existing['description'] ?? '',
    ];
    $form['required'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Required field'),
      '#default_value' => (bool) ($existing['required'] ?? FALSE),
    ];
    $form['translatable'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Users may translate this field'),
      '#default_value' => (bool) ($existing['translatable'] ?? TRUE),
    ];
    $nativeFieldForm = $fieldItem->fieldSettingsForm($form, $form_state);
    if (!empty($nativeFieldForm)) {
      $form['field_settings'] = [
        '#type' => 'details',
        '#title' => $this->t('@type settings', ['@type' => $definition['label']]),
        '#open' => TRUE,
        '#tree' => TRUE,
      ] + $nativeFieldForm;
    }
    $defaultWidget = (!empty($presetStorageSettings['target_type']) && $presetStorageSettings['target_type'] === 'media' && $this->widgetManager->hasDefinition('media_library_widget'))
      ? 'media_library_widget'
      : ($definition['default_widget'] ?? NULL);
    $widgetType = $existing['widget_type'] ?? $defaultWidget;
    if ($widgetType && $widgetType !== 'media_library_widget' && $this->widgetManager->hasDefinition($widgetType)) {
      $widget = $this->widgetManager->createInstance($widgetType, [
        'field_definition' => $this->fieldConfigEntity,
        'settings' => $existing['widget_settings'] ?? [],
        'third_party_settings' => [],
      ]);
      $form['default_value'] = [
        '#type' => 'details',
        '#title' => $this->t('Default value'),
        '#description' => $this->t('The default value for this field, used when creating new content.'),
        '#open' => !empty($existing['default_value']),
        '#tree' => TRUE,
      ];
      $defaultSubForm = ['#parents' => ['default_value']];
      $form['default_value']['widget'] = $widget->form($subItems, $defaultSubForm, $form_state);
    }
    $form['actions'] = ['#type' => 'actions'];
    if ($existing === NULL) {
      $form['actions']['back'] = [
        '#type' => 'submit',
        '#name' => 'step3_back',
        '#value' => $this->t('← Back'),
        '#limit_validation_errors' => [],
        '#submit' => ['::goToStepTwo'],
        '#ajax' => [
          'callback' => '::ajaxRefreshModal',
          'wrapper' => 'combi-subfield-modal-wrapper',
        ],
      ];
    }
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#name' => 'step3_save',
      '#value' => $this->t('Save settings'),
      '#button_type' => 'primary',
      '#submit' => ['::submitForm'],
      '#ajax' => [
        'callback' => '::ajaxSubmitAndClose',
        'wrapper' => 'combi-subfield-modal-wrapper',
      ],
    ];
    return $form;
  }

  /**
   * Creates a dummy entity for native field settings forms.
   */
  protected function createDummyEntity(): EntityInterface {
    if ($this->entityTypeManager->hasDefinition('node')) {
      $bundles = array_keys($this->bundleInfo->getBundleInfo('node'));
      if (!empty($bundles)) {
        return $this->entityTypeManager->getStorage('node')->create(['type' => reset($bundles)]);
      }
    }
    return $this->entityTypeManager->getStorage('user')->create([]);
  }

  /**
   * Handles Step 1 category or single-field card click.
   */
  public function stepOneSubmit(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    $form_state->set('selected_category', $trigger['#category_id'] ?? NULL);
    $form_state->set('selected_field_type', $trigger['#field_type_id'] ?? NULL);
    $form_state->set('step', 2);
    $form_state->setRebuild();
  }

  /**
   * Handles Step 2 submission: saves inline subgroups directly or advances to Step 3.
   */
  public function stepTwoSubmit(array &$form, FormStateInterface $form_state): void {
    $existing = $form_state->get('existing_subfield');
    $selectedType = $existing ? $existing['type'] : (string) ($form_state->getValue('field_type') ?? $form_state->get('selected_field_type'));
    $label = (string) $form_state->getValue('label');
    $name = $existing ? $existing['name'] : (string) $form_state->getValue('name');
    $cardinality = (int) ($form_state->getValue('cardinality') ?? 1);

    $form_state->set('selected_field_type', $selectedType);
    $form_state->set('subfield_label', $label);
    $form_state->set('subfield_name', $name);
    $form_state->set('subfield_cardinality', $cardinality);

    if ($selectedType === 'combi_group') {
      /** @var \Drupal\combi_field\CombiFieldTypeInterface $combiFieldType */
      $combiFieldType = $form_state->get('combi_field_type');
      $parentPath = (string) ($form_state->get('parent_path') ?? '');

      if ($existing !== NULL) {
        $this->combiFieldManager->addSubfield((string) $combiFieldType->id(), $name, 'combi_group', [
          'label' => $label,
          'cardinality' => $cardinality,
        ] + ($existing ?? []), $parentPath);

      }
      else {
        $this->combiFieldManager->addSubfield((string) $combiFieldType->id(), $name, 'combi_group', [
          'label' => $label,
          'cardinality' => $cardinality,
        ], $parentPath);
      }

      $this->messenger()->addStatus($this->t('Saved %label subgroup configuration.', [
        '%label' => $label,
      ]));
      $form_state->setRedirect('combi_field.manage_fields', [
        'combi_field_type' => $combiFieldType->id(),
      ]);
      return;
    }

    $form_state->set('step', 3);
    $form_state->setRebuild();
  }

  /**
   * Returns from Step 2 back to Step 1.
   */
  public function goToStepOne(array &$form, FormStateInterface $form_state): void {
    $form_state->set('selected_category', NULL);
    $form_state->set('selected_field_type', NULL);
    $form_state->set('step', 1);
    $form_state->setRebuild();
  }

  /**
   * Returns from Step 3 back to Step 2.
   */
  public function goToStepTwo(array &$form, FormStateInterface $form_state): void {
    $form_state->set('step', 2);
    $form_state->setRebuild();
  }

  /**
   * Refreshes the modal container via AJAX.
   */
  public function ajaxRefreshModal(array &$form, FormStateInterface $form_state): array {
    return $form;
  }

  /**
   * Checks whether a subfield machine name already exists at the active level.
   */
  public static function subfieldExists(string $value, array $element, FormStateInterface $form_state): bool {
    /** @var \Drupal\combi_field\CombiFieldTypeInterface $combiType */
    $combiType = $form_state->get('combi_field_type');
    $parentPath = (string) ($form_state->get('parent_path') ?? '');
    $subfields = $combiType->getSubfields();
    $segments = $parentPath === '' ? [] : explode('.', $parentPath);
    foreach ($segments as $segment) {
      if (!isset($subfields[$segment]) || ($subfields[$segment]['type'] ?? '') !== 'combi_group') {
        return FALSE;
      }
      $subfields = $subfields[$segment]['subfields'] ?? [];
    }
    return isset($subfields[$value]);
  }

  /**
   * Finds a subfield definition at the given dot-separated subgroup path.
   */
  protected function findSubfieldAtPath(array $subfields, string $parentPath, string $targetName): ?array {
    $segments = $parentPath === '' ? [] : explode('.', $parentPath);
    foreach ($segments as $segment) {
      if (!isset($subfields[$segment]) || ($subfields[$segment]['type'] ?? '') !== 'combi_group') {
        return NULL;
      }
      $subfields = $subfields[$segment]['subfields'] ?? [];
    }
    return $subfields[$targetName] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    /** @var \Drupal\combi_field\CombiFieldTypeInterface $combiType */
    $combiType = $form_state->get('combi_field_type');
    $parentPath = (string) ($form_state->get('parent_path') ?? '');
    $existing = $form_state->get('existing_subfield');
    $name = $existing ? $existing['name'] : (string) $form_state->get('subfield_name');
    $rawFieldType = $existing ? $existing['type'] : (string) $form_state->get('selected_field_type');
    $isMedia = ($rawFieldType === 'media');
    $fieldType = $isMedia ? 'entity_reference' : $rawFieldType;
    $cardinalityMode = $form_state->getValue('cardinality');
    $cardinality = $cardinalityMode === '-1'
    ? -1
    : max(1, (int) $form_state->getValue('cardinality_number', 1));
    $presetStorage = $isMedia ? ['target_type' => 'media'] : [];
    $storageSettings = ($form_state->getValue('storage_settings') ?? []) + $presetStorage + $this->fieldTypeManager->getDefaultStorageSettings($fieldType);
    $fieldSettings = ($form_state->getValue('field_settings') ?? []) + $this->fieldTypeManager->getDefaultFieldSettings($fieldType);
    $defaultValue = [];
    $definition = $this->fieldTypeManager->getDefinition($fieldType);
    $defaultWidget = $isMedia && $this->widgetManager->hasDefinition('media_library_widget')
    ? 'media_library_widget'
    : ($definition['default_widget'] ?? NULL);
    $widgetType = $existing['widget_type'] ?? $defaultWidget;
    if ($widgetType && $form_state->hasValue(['default_value', 'widget'])) {
      $tempDef = $this->treeManager->createSubfieldStorageDefinition($name, [
        'name' => $name,
        'label' => (string) $form_state->getValue('label'),
        'type' => $fieldType,
        'cardinality' => $cardinality,
        'storage_settings' => $storageSettings,
        'field_settings' => $fieldSettings,
      ]);
      $widget = $this->widgetManager->createInstance($widgetType, [
        'field_definition' => $tempDef,
        'settings' => $existing['widget_settings'] ?? [],
        'third_party_settings' => [],
      ]);
      $rawDefault = $form_state->getValue(['default_value', 'widget']) ?? [];
      $defaultValue = $widget->massageFormValues($rawDefault, $form, $form_state);
    }
    $options = [
      'label' => (string) $form_state->getValue('label'),
      'description' => (string) ($form_state->getValue('description') ?? ''),
      'cardinality' => $cardinality,
      'required' => (bool) $form_state->getValue('required'),
      'translatable' => (bool) $form_state->getValue('translatable'),
      'storage_settings' => $storageSettings,
      'field_settings' => $fieldSettings,
      'default_value' => $defaultValue,
    ];
    if ($isMedia && !$existing) {
      $options['widget_type'] = $defaultWidget;
      $options['formatter_type'] = 'entity_reference_entity_view';
    }
    if ($existing) {
      $options['weight'] = $existing['weight'] ?? 0;
      $options['widget_type'] = $existing['widget_type'] ?? $defaultWidget;
      $options['widget_settings'] = $existing['widget_settings'] ?? [];
      $options['formatter_type'] = $existing['formatter_type'] ?? $definition['default_formatter'];
      $options['formatter_settings'] = $existing['formatter_settings'] ?? [];
    }
    $this->combiFieldManager->addSubfield((string) $combiType->id(), $name, $rawFieldType, $options, $parentPath);
    $this->messenger()->addStatus($this->t('Saved %label configuration.', [
      '%label' => $options['label'],
    ]));
    $form_state->setRedirect('combi_field.manage_fields', [
      'combi_field_type' => $combiType->id(),
    ]);
  }

  /**
   * Closes the modal dialog and redirects back to Manage Fields.
   */
  public function ajaxSubmitAndClose(array &$form, FormStateInterface $form_state): AjaxResponse|array {
    if ($form_state->hasAnyErrors()) {
      return $form;
    }
    /** @var \Drupal\combi_field\CombiFieldTypeInterface $combiType */
    $combiType = $form_state->get('combi_field_type');
    $response = new AjaxResponse();
    $response->addCommand(new CloseModalDialogCommand());
    $response->addCommand(new RedirectCommand(
    Url::fromRoute('combi_field.manage_fields', [
      'combi_field_type' => $combiType->id(),
    ])->toString()
    ));
    return $response;
  }

}
