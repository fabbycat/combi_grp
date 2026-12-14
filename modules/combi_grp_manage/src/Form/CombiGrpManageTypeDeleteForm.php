<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 *
 */
final class CombiGrpManageTypeDeleteForm extends EntityDeleteForm {

  /**
   *
   */
  public function getQuestion(): TranslatableMarkup {
    return new TranslatableMarkup('Are you sure you want to delete the combi group type %name?', [
      '%name' => $this->entity->label(),
    ]);
  }

  /**
   *
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $label = $this->entity->label();
    parent::submitForm($form, $form_state);

    $this->messenger()->addStatus(new TranslatableMarkup('Deleted combi group type %label.', [
      '%label' => $label,
    ]));

    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
