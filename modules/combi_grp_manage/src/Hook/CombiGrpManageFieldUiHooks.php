<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Hook;

use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeQuotaValidatorInterface;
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
 *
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

    $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($bundleId);
    if (!$bundle instanceof CombiGrpTypeInterface) {
      return;
    }

    $table = &$form['fields'];
    $colCount = isset($table['#header']) ? count($table['#header']) : 5;
    $tree = $this->buildSubgroupTree($bundle->getLevels());

    foreach ($tree as $subgroup) {
      $subKey = 'subgroup_header__' . $subgroup->machineName;
      $indent = str_repeat('— ', $subgroup->level);

      $row = [
        '#attributes' => [
          'class' => ['combi-grp-subgroup-row'],
          'style' => 'background-color: var(--color-bg-neutral-subtle, rgba(255, 255, 255, 0.06)); color: inherit; font-weight: 600;',
        ],
        '#row_type' => 'group',
        'human_name' => [
          '#markup' => new TranslatableMarkup('@indent<strong>@label</strong> <span class="description">(Subgroup · Level @level)</span>', [
            '@indent' => $indent,
            '@label' => $subgroup->label,
            '@level' => $subgroup->level,
          ]),
          '#wrapper_attributes' => ['colspan' => max(1, $colCount - 2)],
        ],
        'parent_wrapper' => [
          'parent' => [
            '#type' => 'hidden',
            '#value' => '',
            '#attributes' => ['class' => ['js-field-parent', 'field-parent']],
          ],
          'hidden_name' => [
            '#type' => 'hidden',
            '#value' => $subKey,
            '#attributes' => ['class' => ['field-name']],
          ],
        ],
        'weight' => [
          '#type' => 'hidden',
          '#value' => 0,
          '#attributes' => ['class' => ['field-weight']],
        ],
      ];

      // Insert subgroup banner row before the first field belonging to this subgroup.
      $subgroupFields = $this->levelResolver->getFieldNamesForSubgroup($bundleId, $subgroup->machineName);
      $inserted = FALSE;

      foreach ($subgroupFields as $fieldName) {
        if (isset($table[$fieldName])) {
          $fieldIndent = str_repeat('— ', $subgroup->level + 1);
          if (isset($table[$fieldName]['human_name']['#plain_text'])) {
            $table[$fieldName]['human_name']['#plain_text'] = $fieldIndent . $table[$fieldName]['human_name']['#plain_text'];
          }
          elseif (isset($table[$fieldName]['human_name']['#markup'])) {
            $table[$fieldName]['human_name']['#markup'] = $fieldIndent . $table[$fieldName]['human_name']['#markup'];
          }

          if (!$inserted) {
            $pos = array_search($fieldName, array_keys($table), TRUE);
            if ($pos !== FALSE) {
              $table = array_slice($table, 0, $pos, TRUE)
                + [$subKey => $row]
                + array_slice($table, $pos, NULL, TRUE);
              $inserted = TRUE;
            }
          }
        }
      }

      if (!$inserted) {
        $table[$subKey] = $row;
      }
    }
  }

  /**
 *
 */
  #[Hook('form_field_ui_field_storage_add_form_alter')]
  public function captureTargetSubgroupOnAdd(array &$form, FormStateInterface $formState): void {
    if ($formState->get('entity_type_id') !== 'combi_grp') {
      return;
    }

    $subgroup = $this->requestStack->getCurrentRequest()?->query->get('subgroup');
    if (is_string($subgroup) && $subgroup !== '') {
      $this->tempStoreFactory->get('combi_grp_manage')->set('pending_subgroup', $subgroup);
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
    $pendingSubgroup = $store->get('pending_subgroup');
    if ($fieldConfig->isNew() && is_string($pendingSubgroup) && isset($options[$pendingSubgroup])) {
      $defaultSubgroups = [$pendingSubgroup];
      $store->delete('pending_subgroup');
    }
    else {
      $defaultSubgroups = $this->levelResolver->getSubgroupsForField($fieldConfig);
    }
    $form['combi_grp_subgroups'] = [
      '#type' => 'checkboxes',
      '#title' => new TranslatableMarkup('Group / subgroup placement'),
      '#description' => new TranslatableMarkup('Select which group or subgroup displays this field.'),
      '#options' => $options,
      '#default_value' => $defaultSubgroups,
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
    $selected = array_keys(array_filter((array) $formState->getValue('combi_grp_subgroups')));
    foreach ($selected as $subgroupKey) {
      if (in_array($subgroupKey, $existingSubgroups, TRUE)) {
        continue;
      }
      $level = $subgroupKey === 'root' ? 0 : ($levelDefs[$subgroupKey]->level ?? 0);
      if (!$this->quotaValidator->canAddFieldToLevel($bundleId, $level)) {
        $formState->setErrorByName('combi_grp_subgroups', new TranslatableMarkup(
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
    $selected = array_keys(array_filter((array) $formState->getValue('combi_grp_subgroups')));
    $this->levelResolver->assignFieldToSubgroups($fieldConfig, $selected);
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
