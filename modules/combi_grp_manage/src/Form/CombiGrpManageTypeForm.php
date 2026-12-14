<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\Core\Entity\BundleEntityFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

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
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeInterface $bundle */
    $bundle = $this->entity;

    $status = parent::save($form, $form_state);

    $this->messenger()->addStatus(new TranslatableMarkup('Saved combi group type %label.', [
      '%label' => $bundle->label(),
    ]));

    $form_state->setRedirectUrl($bundle->toUrl('collection'));
    return $status;
  }

}
