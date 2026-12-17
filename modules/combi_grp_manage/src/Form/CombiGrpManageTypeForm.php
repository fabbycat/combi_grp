<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\Core\Entity\BundleEntityFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\field_ui\FieldUI;

/**
 *
 */
final class CombiGrpManageTypeForm extends BundleEntityFormBase {

  /**
   *
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeInterface $bundle */
    $bundle = $this->entity;

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => new TranslatableMarkup('Label'),
      '#maxlength' => 255,
      '#default_value' => $bundle->label(),
      '#required' => TRUE,
    ];

    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $bundle->id(),
      '#maxlength' => 32,
      '#machine_name' => [
        'exists' => ['\Drupal\combi_grp_type\Entity\CombiGrpType', 'load'],
      ],
      '#disabled' => !$bundle->isNew(),
    ];

    $form['description'] = [
      '#type' => 'textarea',
      '#title' => new TranslatableMarkup('Description'),
      '#default_value' => $bundle->getDescription(),
      '#rows' => 2,
    ];

    return $this->protectBundleIdElement($form);
  }

  /**
   *
   */
  protected function actions(array $form, FormStateInterface $form_state): array {
    $actions = parent::actions($form, $form_state);

    if ($this->moduleHandler->moduleExists('field_ui') && $this->entity->isNew()) {
      $actions['save_continue'] = $actions['submit'];
      $actions['save_continue']['#value'] = new TranslatableMarkup('Save and manage fields');
      $actions['save_continue']['#redirect'] = TRUE;
    }

    return $actions;
  }

  /**
   *
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeInterface $bundle */
    $bundle = $this->entity;

    $status = parent::save($form, $form_state);

    $this->messenger()->addStatus(new TranslatableMarkup('Saved combi group %label.', [
      '%label' => $bundle->label(),
    ]));

    $trigger = $form_state->getTriggeringElement();
    if (!empty($trigger['#redirect'])) {
      $form_state->setRedirectUrl(FieldUI::getOverviewRouteInfo('combi_grp', $bundle->id()));
    }
    else {
      $form_state->setRedirectUrl($bundle->toUrl('collection'));
    }

    return $status;
  }

}
