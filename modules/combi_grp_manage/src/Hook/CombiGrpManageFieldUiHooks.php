<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Hook;

use Drupal\combi_grp\Contract\CombiGrpHierarchyTableHelperInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeQuotaValidatorInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldConfigInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
final readonly class CombiGrpManageFieldUiHooks {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CombiGrpTypeLevelResolverInterface $levelResolver,
    private CombiGrpTypeQuotaValidatorInterface $quotaValidator,
    private CombiGrpHierarchyTableHelperInterface $tableHelper,
    private PrivateTempStoreFactory $tempStoreFactory,
    private RequestStack $requestStack,
  ) {}

  /**
 *
 */
  #[Hook('form_field_ui_field_storage_add_form_alter')]
  public function captureTargetSubgroupOnAdd(array &$form, FormStateInterface $formState): void {
    $store = $this->tempStoreFactory->get('combi_grp_manage');
    $subgroup = (string) ($this->requestStack->getCurrentRequest()?->query->get('subgroup') ?? '');
    $formState->set('combi_grp_pending_subgroup', $subgroup);
    $form['#attributes']['data-combi-grp-subgroup'] = $subgroup;

    if ($subgroup !== '') {
      $store->set('pending_subgroup', $subgroup);
      return;
    }

    $store->delete('pending_subgroup');
  }

  /**
 *
 */
  #[Hook('form_field_config_edit_form_alter')]
  public function alterFieldConfigForm(array &$form, FormStateInterface $formState): void {
    $fieldConfig = $this->extractFieldConfig($formState);
    if ($fieldConfig === NULL || $fieldConfig->getTargetEntityTypeId() !== 'combi_grp') {
      return;
    }

    $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($fieldConfig->getTargetBundle());
    if (!$bundle instanceof CombiGrpTypeInterface) {
      return;
    }

    $rootLabel = new TranslatableMarkup('@label (Level 0 - Root)', ['@label' => $bundle->label()]);
    $form['combi_grp_subgroup'] = [
      '#type' => 'select',
      '#title' => new TranslatableMarkup('Combi group placement'),
      '#description' => new TranslatableMarkup('Select whether this field belongs to the root group or a nested subgroup.'),
      '#options' => $this->tableHelper->buildSubgroupSelectOptions($bundle->getLevels(), $rootLabel),
      '#default_value' => $this->resolveDefaultSubgroup($fieldConfig),
      '#weight' => -10,
      '#required' => TRUE,
    ];

    $form['#validate'][] = [$this, 'validateFieldConfigSubgroups'];
    $form['actions']['submit']['#submit'][] = [$this, 'submitFieldConfigSubgroups'];
  }

  /**
   *
   */
  public function validateFieldConfigSubgroups(array &$form, FormStateInterface $formState): void {
    $fieldConfig = $this->extractFieldConfig($formState);
    if ($fieldConfig === NULL || !isset($form['combi_grp_subgroup'])) {
      return;
    }

    $existing = $fieldConfig->isNew() ? [] : $this->levelResolver->getSubgroupsForField($fieldConfig);
    $selected = (string) $formState->getValue('combi_grp_subgroup');
    if ($selected === '' || in_array($selected, $existing, TRUE)) {
      return;
    }

    $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($fieldConfig->getTargetBundle());
    $targetLevel = $bundle instanceof CombiGrpTypeInterface && isset($bundle->getLevels()[$selected])
      ? $bundle->getLevels()[$selected]->level
      : 0;

    if (!$this->quotaValidator->canAddFieldToLevel($fieldConfig->getTargetBundle(), $targetLevel)) {
      $formState->setErrorByName('combi_grp_subgroup', new TranslatableMarkup(
        'Cannot assign this field to level @level: maximum fields per group reached.',
        ['@level' => $targetLevel],
      ));
    }
  }

  /**
   *
   */
  public function submitFieldConfigSubgroups(array $form, FormStateInterface $formState): void {
    $fieldConfig = $this->extractFieldConfig($formState);
    if ($fieldConfig === NULL || !isset($form['combi_grp_subgroup'])) {
      return;
    }

    $selected = (string) $formState->getValue('combi_grp_subgroup');
    if ($selected !== '') {
      $this->levelResolver->assignFieldToSubgroup($fieldConfig->getTargetBundle(), $fieldConfig->getName(), $selected);
    }
  }

  /**
   *
   */
  private function extractFieldConfig(FormStateInterface $formState): ?FieldConfigInterface {
    $formObject = $formState->getFormObject();
    $entity = $formObject instanceof EntityFormInterface ? $formObject->getEntity() : NULL;
    return $entity instanceof FieldConfigInterface ? $entity : NULL;
  }

  /**
   *
   */
  private function resolveDefaultSubgroup(FieldConfigInterface $fieldConfig): string {
    $store = $this->tempStoreFactory->get('combi_grp_manage');
    $pending = $store->get('pending_subgroup');
    if (is_string($pending) && $pending !== '') {
      $store->delete('pending_subgroup');
      return $pending;
    }

    $saved = $this->levelResolver->getSubgroupsForField($fieldConfig);
    return $saved[0] ?? 'root';
  }

}
