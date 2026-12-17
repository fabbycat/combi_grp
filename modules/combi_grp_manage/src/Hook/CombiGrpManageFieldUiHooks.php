<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Hook;

use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeQuotaValidatorInterface;
use Drupal\Core\Entity\Display\EntityDisplayInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\field\FieldConfigInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 *
 */
final readonly class CombiGrpManageFieldUiHooks {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CombiGrpTypeLevelResolverInterface $levelResolver,
    private CombiGrpTypeQuotaValidatorInterface $quotaValidator,
    private RequestStack $requestStack,
    private PrivateTempStoreFactory $tempStoreFactory,
  ) {}

  /**
 * .
 */
  #[Hook('form_entity_form_display_edit_form_alter')]
  #[Hook('form_entity_view_display_edit_form_alter')]
  public function alterDisplayOverviewForm(array &$form, FormStateInterface $formState): void {
    $bundleParam = \Drupal::routeMatch()->getParameter('combi_grp_type');
    $bundleId = $bundleParam instanceof CombiGrpTypeInterface
      ? $bundleParam->id()
      : (string) ($form['#bundle'] ?? $bundleParam ?? '');

    if ($bundleId === '' || !isset($form['fields'])) {
      return;
    }

    $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($bundleId);
    if (!$bundle instanceof CombiGrpTypeInterface) {
      return;
    }

    /** @var \Drupal\Core\Entity\EntityFormInterface $formObject */
    $formObject = $formState->getFormObject();
    $display = $formObject->getEntity();
    $savedSubgroups = $display instanceof EntityDisplayInterface
      ? (array) $display->getThirdPartySetting('combi_grp_manage', 'subgroups', [])
      : [];

    $table = &$form['fields'];
    $form['#groups'] = $form['#groups'] ?? [];
    $tree = $this->buildSubgroupTree($bundle->getLevels());

    foreach ($tree as $subgroup) {
      $subKey = 'subgroup__' . $subgroup->machineName;
      $parentSubKey = ($subgroup->parentMachineName !== '' && $subgroup->parentMachineName !== 'root')
        ? 'subgroup__' . $subgroup->parentMachineName
        : '';

      $subgroupFields = $this->levelResolver->getFieldNamesForSubgroup($bundleId, $subgroup->machineName);

      // Determine initial region: saved setting, or 'content' if any child field is active, else 'hidden'.
      $region = $savedSubgroups[$subgroup->machineName]['region'] ?? NULL;
      if ($region === NULL) {
        $hasActiveField = FALSE;
        foreach ($subgroupFields as $fieldName) {
          if (($table[$fieldName]['region']['#default_value'] ?? 'hidden') === 'content') {
            $hasActiveField = TRUE;
            break;
          }
        }
        $region = $hasActiveField ? 'content' : 'hidden';
      }

      $weight = (int) ($savedSubgroups[$subgroup->machineName]['weight'] ?? ($subgroup->level * 10));

      // Register with Field UI's native group hierarchy so dragging out of Disabled moves all children.
      $form['#groups'][$subKey] = (object) [
        'group_name' => $subKey,
        'parent_name' => $parentSubKey,
        'weight' => $weight,
        'region' => $region,
        'children' => $subgroupFields,
      ];

      $table[$subKey] = [
        '#attributes' => [
          'class' => ['draggable', 'field-group', 'combi-grp-subgroup-row'],
          'style' => 'background-color: var(--color-bg-neutral-subtle, rgba(255, 255, 255, 0.06)); color: inherit; font-weight: 600;',
        ],
        '#row_type' => 'group',
        '#region_callback' => [static::class, 'getSubgroupRowRegion'],
        'human_name' => [
          '#markup' => new TranslatableMarkup('<strong>@label</strong> <span class="description">(Subgroup · Level @level)</span>', [
            '@label' => $subgroup->label,
            '@level' => $subgroup->level,
          ]),
        ],
        'weight' => [
          '#type' => 'textfield',
          '#title' => new TranslatableMarkup('Weight for @title', ['@title' => $subgroup->label]),
          '#title_display' => 'invisible',
          '#default_value' => $weight,
          '#size' => 3,
          '#attributes' => ['class' => ['field-weight']],
        ],
        'parent_wrapper' => [
          'parent' => [
            '#type' => 'select',
            '#title' => new TranslatableMarkup('Parent for @title', ['@title' => $subgroup->label]),
            '#title_display' => 'invisible',
            '#options' => $this->buildParentOptions($tree, $subgroup->machineName),
            '#default_value' => $parentSubKey,
            '#attributes' => ['class' => ['js-field-parent', 'field-parent']],
            '#parents' => ['fields', $subKey, 'parent'],
          ],
          'hidden_name' => [
            '#type' => 'hidden',
            '#default_value' => $subKey,
            '#attributes' => ['class' => ['field-name']],
          ],
        ],
        'region' => [
          '#type' => 'select',
          '#title' => new TranslatableMarkup('Region for @title', ['@title' => $subgroup->label]),
          '#title_display' => 'invisible',
          '#options' => [
            'content' => new TranslatableMarkup('Content'),
            'hidden' => new TranslatableMarkup('Disabled'),
          ],
          '#default_value' => $region,
          '#attributes' => ['class' => ['field-region']],
        ],
        'plugin' => [
          'type' => [
            '#markup' => new TranslatableMarkup('Subgroup wrapper'),
          ],
        ],
        'settings_summary' => ['#markup' => ''],
        'settings_edit' => ['#markup' => ''],
      ];

      // Bind each child field to its parent subgroup so Field UI nests and moves them together.
      foreach ($subgroupFields as $fieldName) {
        if (!isset($table[$fieldName])) {
          continue;
        }
        $table[$fieldName]['parent_wrapper']['parent']['#options'][$subKey] = $subgroup->label;
        $table[$fieldName]['parent_wrapper']['parent']['#default_value'] = $subKey;
        $table[$fieldName]['region']['#default_value'] = $region;
      }
    }

    // Ensure all other rows also include subgroup parent options so tabledrag validation passes.
    $allGroupOptions = ['' => new TranslatableMarkup('- None -')];
    foreach ($tree as $subgroup) {
      $allGroupOptions['subgroup__' . $subgroup->machineName] = $subgroup->label;
    }

    foreach ($table as &$row) {
      if (is_array($row) && isset($row['parent_wrapper']['parent']['#options'])) {
        $row['parent_wrapper']['parent']['#options'] = $allGroupOptions;
      }
    }
    unset($row);

    // Replace the submit registration at the bottom of alterDisplayOverviewForm() with:
    // Replace the submit registration at the bottom of alterDisplayOverviewForm() with:
    $form['#validate'] = $form['#validate'] ?? [];
    array_unshift($form['#validate'], [static::class, 'extractSubgroupsFromDisplayForm']);

  }

  /**
   *
   */
  public static function getSubgroupRowRegion(array $row): string {
    return $row['region']['#value'] ?? $row['region']['#default_value'] ?? 'hidden';
  }

  /**
   *
   */
  public static function extractSubgroupsFromDisplayForm(array &$form, FormStateInterface $formState): void {
    /** @var \Drupal\Core\Entity\EntityFormInterface $formObject */
    $formObject = $formState->getFormObject();
    $display = $formObject->getEntity();

    if (!$display instanceof EntityDisplayInterface) {
      return;
    }

    $fieldsValues = (array) $formState->getValue('fields');
    $subgroupSettings = [];

    foreach ($fieldsValues as $key => $values) {
      if (str_starts_with((string) $key, 'subgroup__')) {
        $machineName = substr((string) $key, strlen('subgroup__'));
        $subgroupSettings[$machineName] = [
          'region' => (string) ($values['region'] ?? 'hidden'),
          'weight' => (int) ($values['weight'] ?? 0),
        ];
        unset($fieldsValues[$key]);
      }
    }

    // Clear virtual subgroup parent pointers so core EntityDisplayFormBase saves fields cleanly.
    foreach ($fieldsValues as &$values) {
      if (is_array($values) && isset($values['parent']) && str_starts_with((string) $values['parent'], 'subgroup__')) {
        $values['parent'] = '';
      }
    }
    unset($values);

    $formState->setValue('fields', $fieldsValues);
    $display->setThirdPartySetting('combi_grp_manage', 'subgroups', $subgroupSettings);
  }

  /**
   *
   */
  public function submitDisplayOverviewForm(array $form, FormStateInterface $formState): void {
    /** @var \Drupal\Core\Entity\EntityFormInterface $formObject */
    $formObject = $formState->getFormObject();
    $display = $formObject->getEntity();

    if (!$display instanceof EntityDisplayInterface) {
      return;
    }

    $fieldsValues = (array) $formState->getValue('fields');
    $subgroupSettings = [];

    foreach ($fieldsValues as $key => $values) {
      if (str_starts_with((string) $key, 'subgroup__')) {
        $machineName = substr((string) $key, strlen('subgroup__'));
        $subgroupSettings[$machineName] = [
          'region' => (string) ($values['region'] ?? 'hidden'),
          'weight' => (int) ($values['weight'] ?? 0),
        ];
        unset($fieldsValues[$key]);
      }
    }

    // Clear virtual subgroup parent pointers so core EntityDisplayFormBase saves fields cleanly.
    foreach ($fieldsValues as $key => &$values) {
      if (is_array($values) && isset($values['parent']) && str_starts_with((string) $values['parent'], 'subgroup__')) {
        $values['parent'] = '';
      }
    }
    unset($values);

    $formState->setValue('fields', $fieldsValues);
    $display->setThirdPartySetting('combi_grp_manage', 'subgroups', $subgroupSettings);
  }

  /**
   * @param \Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition[] $tree
   * @return array<string, string|\Drupal\Core\StringTranslation\TranslatableMarkup>
   */
  private function buildParentOptions(array $tree, string $excludeMachineName): array {
    $options = ['' => new TranslatableMarkup('- None -')];
    foreach ($tree as $def) {
      if ($def->machineName !== $excludeMachineName) {
        $options['subgroup__' . $def->machineName] = $def->label;
      }
    }
    return $options;
  }

  /**
 *
 */
  #[Hook('form_field_ui_field_storage_add_form_alter')]
  public function captureTargetSubgroupOnAdd(array &$form, FormStateInterface $formState): void {
    $store = $this->tempStoreFactory->get('combi_grp_manage');
    $subgroup = $this->extractSubgroupFromRequest();
    if ($subgroup !== NULL) {
      $store->set('pending_subgroup', $subgroup);
    }
    else {
      $store->delete('pending_subgroup');
    }
  }

  /**
 *
 */
  #[Hook('form_field_config_edit_form_alter')]
  public function alterFieldConfigForm(array &$form, FormStateInterface $formState): void {
    /** @var \Drupal\Core\Entity\EntityFormInterface $formObject */
    $formObject = $formState->getFormObject();
    $fieldConfig = $formObject->getEntity();

    if (!$fieldConfig instanceof FieldConfigInterface || $fieldConfig->getTargetEntityTypeId() !== 'combi_grp') {
      return;
    }

    $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($fieldConfig->getTargetBundle());
    if (!$bundle instanceof CombiGrpTypeInterface) {
      return;
    }

    $options = [
      'root' => new TranslatableMarkup('@label (Level 0 · Root)', ['@label' => $bundle->label()]),
    ];

    foreach ($this->buildSubgroupTree($bundle->getLevels()) as $def) {
      $indent = str_repeat('— ', $def->level);
      $options[$def->machineName] = new TranslatableMarkup('@indent@label (Level @num)', [
        '@indent' => $indent,
        '@label' => $def->label,
        '@num' => $def->level,
      ]);
    }

    $store = $this->tempStoreFactory->get('combi_grp_manage');
    $pendingSubgroup = $this->extractSubgroupFromRequest() ?? $store->get('pending_subgroup');

    if ($fieldConfig->isNew() && is_string($pendingSubgroup) && isset($options[$pendingSubgroup])) {
      $defaultSubgroup = $pendingSubgroup;
      $store->delete('pending_subgroup');
    }
    else {
      $savedSubgroups = $this->levelResolver->getSubgroupsForField($fieldConfig);
      $defaultSubgroup = $savedSubgroups[0] ?? 'root';
    }

    $form['combi_grp_subgroup'] = [
      '#type' => 'radios',
      '#title' => new TranslatableMarkup('Group / subgroup placement'),
      '#description' => new TranslatableMarkup('Select the parent group or subgroup that contains this field.'),
      '#options' => $options,
      '#default_value' => $defaultSubgroup,
      '#required' => TRUE,
      '#weight' => -5,
    ];

    $form['#validate'][] = [$this, 'validateFieldConfigSubgroups'];
    $form['actions']['submit']['#submit'][] = [$this, 'submitFieldConfigSubgroups'];
  }

  /**
   *
   */
  public function validateFieldConfigSubgroups(array &$form, FormStateInterface $formState): void {
    /** @var \Drupal\Core\Entity\EntityFormInterface $formObject */
    $formObject = $formState->getFormObject();
    $fieldConfig = $formObject->getEntity();

    if (!$fieldConfig instanceof FieldConfigInterface) {
      return;
    }

    $bundleId = $fieldConfig->getTargetBundle();
    $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($bundleId);
    $levelDefs = $bundle instanceof CombiGrpTypeInterface ? $bundle->getLevels() : [];

    $existingSubgroups = $fieldConfig->isNew() ? [] : $this->levelResolver->getSubgroupsForField($fieldConfig);
    $selectedSubgroup = (string) $formState->getValue('combi_grp_subgroup');

    if ($selectedSubgroup !== '' && !in_array($selectedSubgroup, $existingSubgroups, TRUE)) {
      $level = $selectedSubgroup === 'root' ? 0 : ($levelDefs[$selectedSubgroup]->level ?? 0);
      if (!$this->quotaValidator->canAddFieldToLevel($bundleId, $level)) {
        $formState->setErrorByName('combi_grp_subgroup', new TranslatableMarkup(
          'Level @level has reached the maximum limit of fields per group (including nested subgroups).',
          ['@level' => $level],
        ));
      }
    }
  }

  /**
   *
   */
  public function submitFieldConfigSubgroups(array $form, FormStateInterface $formState): void {
    /** @var \Drupal\Core\Entity\EntityFormInterface $formObject */
    $formObject = $formState->getFormObject();
    $fieldConfig = $formObject->getEntity();

    if (!$fieldConfig instanceof FieldConfigInterface) {
      return;
    }

    $selectedSubgroup = (string) $formState->getValue('combi_grp_subgroup');
    if ($selectedSubgroup !== '') {
      $this->levelResolver->assignFieldToSubgroups($fieldConfig, [$selectedSubgroup]);
    }
  }

  /**
   *
   */
  private function extractSubgroupFromRequest(): ?string {
    $request = $this->requestStack->getCurrentRequest();
    if ($request === NULL) {
      return NULL;
    }

    $subgroup = $request->query->get('subgroup');
    if (is_string($subgroup) && $subgroup !== '') {
      return $subgroup;
    }

    // Fallback: inspect Referer query string when Drupal 12 transitions across AJAX modal steps.
    $referer = (string) $request->headers->get('referer', '');
    if ($referer !== '') {
      $queryString = parse_url($referer, PHP_URL_QUERY);
      if (is_string($queryString)) {
        parse_str($queryString, $queryParams);
        if (!empty($queryParams['subgroup']) && is_string($queryParams['subgroup'])) {
          return $queryParams['subgroup'];
        }
      }
    }

    return NULL;
  }

  /**
   * Orders subgroups depth-first beneath their respective parent subgroups.
   *
   * @param array<string, \Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition> $levels
   *
   * @return \Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition[]
   */
  private function buildSubgroupTree(array $levels, string $parentMachineName = ''): array {
    $ordered = [];
    foreach ($levels as $def) {
      if ($def->level === 0 || $def->machineName === '') {
        continue;
      }
      $currentParent = $def->parentMachineName === 'root' ? '' : $def->parentMachineName;
      if ($currentParent === $parentMachineName) {
        array_push($ordered, $def);
        $children = $this->buildSubgroupTree($levels, $def->machineName);
        if ($children !== []) {
          array_push($ordered, ...$children);
        }
      }
    }
    return $ordered;
  }

}
