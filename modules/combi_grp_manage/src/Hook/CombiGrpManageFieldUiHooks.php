<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Hook;

use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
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

    $options = [];
    foreach ($bundle->getLevels() as $levelDef) {
      $options[(string) $levelDef->level] = new TranslatableMarkup('Level @num: @label', [
        '@num' => $levelDef->level,
        '@label' => $levelDef->label,
      ]);
    }

    if ($options === []) {
      $options['1'] = new TranslatableMarkup('Level 1');
    }

    $currentLevels = array_map('strval', $this->levelResolver->getLevelsForField($fieldConfig));

    $form['combi_grp_levels'] = [
      '#type' => 'checkboxes',
      '#title' => new TranslatableMarkup('Active Hierarchy Levels'),
      '#description' => new TranslatableMarkup('Select which internal levels of %bundle display this field.', [
        '%bundle' => $bundle->label(),
      ]),
      '#options' => $options,
      '#default_value' => $currentLevels,
      '#required' => TRUE,
      '#weight' => -5,
    ];

    $form['actions']['submit']['#submit'][] = [$this, 'submitFieldConfigLevels'];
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
