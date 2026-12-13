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
use Drupal\field\FieldConfigInterface;

/**
 *
 */
final readonly class CombiGrpManageFieldUiHooks {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CombiGrpTypeLevelResolverInterface $levelResolver,
    private CombiGrpTypeQuotaValidatorInterface $quotaValidator,
  ) {}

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
      '0' => new TranslatableMarkup('Level 0: @label (Root)', ['@label' => $bundle->label()]),
    ];

    foreach ($bundle->getLevels() as $levelDef) {
      if ($levelDef->level === 0) {
        continue;
      }
      $options[(string) $levelDef->level] = new TranslatableMarkup('Level @num: @label', [
        '@num' => $levelDef->level,
        '@label' => $levelDef->label,
      ]);
    }

    $currentLevels = array_map('strval', $this->levelResolver->getLevelsForField($fieldConfig));

    $form['combi_grp_levels'] = [
      '#type' => 'checkboxes',
      '#title' => new TranslatableMarkup('Active Hierarchy Levels'),
      '#description' => new TranslatableMarkup('Select which wrapper levels of %bundle display this field.', [
        '%bundle' => $bundle->label(),
      ]),
      '#options' => $options,
      '#default_value' => $currentLevels,
      '#required' => TRUE,
      '#weight' => -5,
    ];

    $form['#validate'][] = [$this, 'validateFieldConfigLevels'];
    $form['actions']['submit']['#submit'][] = [$this, 'submitFieldConfigLevels'];
  }

  /**
   *
   */
  public function validateFieldConfigLevels(array &$form, FormStateInterface $formState): void {
    /** @var \Drupal\Core\Entity\EntityFormInterface $formObject */
    $formObject = $formState->getFormObject();
    $fieldConfig = $formObject->getEntity();

    if (!$fieldConfig instanceof FieldConfigInterface) {
      return;
    }

    $bundleId = $fieldConfig->getTargetBundle();
    $existingLevels = $fieldConfig->isNew() ? [] : $this->levelResolver->getLevelsForField($fieldConfig);
    $selected = array_map('intval', array_keys(array_filter((array) $formState->getValue('combi_grp_levels'))));

    foreach ($selected as $level) {
      // Skip quota check if this field was already assigned to this level.
      if (in_array($level, $existingLevels, TRUE)) {
        continue;
      }

      if (!$this->quotaValidator->canAddFieldToLevel($bundleId, $level)) {
        $formState->setErrorByName('combi_grp_levels', new TranslatableMarkup(
          'Level @level has reached the maximum limit of fields per group (including nested subgroups).',
          ['@level' => $level],
        ));
      }
    }
  }

  /**
   *
   */
  public function submitFieldConfigLevels(array $form, FormStateInterface $formState): void {
    /** @var \Drupal\Core\Entity\EntityFormInterface $formObject */
    $formObject = $formState->getFormObject();
    $fieldConfig = $formObject->getEntity();

    if (!$fieldConfig instanceof FieldConfigInterface) {
      return;
    }

    $selected = array_filter((array) $formState->getValue('combi_grp_levels'));
    $levels = array_map('intval', array_keys($selected));
    $this->levelResolver->assignFieldToLevels($fieldConfig, $levels);
  }

}
