<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

final class CombiGrpManageAddSubgroupForm extends FormBase {

  public function getFormId(): string {
    return 'combi_grp_manage_add_subgroup_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?CombiGrpTypeInterface $combi_grp_type = NULL): array {
    $form['placeholder'] = [
      '#markup' => new TranslatableMarkup('Subgroup configuration for %label.', [
        '%label' => $combi_grp_type?->label() ?? '',
      ]),
    ];

    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {}

}
