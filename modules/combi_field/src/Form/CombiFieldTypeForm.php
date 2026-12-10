<?php

declare(strict_types=1);

namespace Drupal\combi_field\Form;

use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Form controller for creating and editing CombiFieldType entities.
 */
final class CombiFieldTypeForm extends EntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    /** @var \Drupal\combi_field\CombiFieldTypeInterface $combiType */
    $combiType = $this->entity;

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#maxlength' => 255,
      '#default_value' => $combiType->label(),
      '#required' => TRUE,
    ];

    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $combiType->id(),
      '#maxlength' => 16,
      '#machine_name' => [
        'exists' => '\Drupal\combi_field\Entity\CombiFieldType::load',
      ],
      '#disabled' => !$combiType->isNew(),
    ];

    $form['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Description'),
      '#default_value' => $combiType->get('description') ?? '',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  protected function actions(array $form, FormStateInterface $form_state): array {
    $actions = parent::actions($form, $form_state);

    if ($this->entity->isNew()) {
      $actions['submit']['#value'] = $this->t('Save and manage fields');
      $actions['submit']['#submit'][] = '::redirectToManageFields';
    }
    else {
      $actions['submit']['#value'] = $this->t('Save');
    }

    return $actions;
  }

  /**
   * Redirects newly created Combi fields straight to Manage fields.
   */
  public function redirectToManageFields(array $form, FormStateInterface $form_state): void {
    $form_state->setRedirect('combi_field.manage_fields', [
      'combi_field_type' => $this->entity->id(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\combi_field\CombiFieldTypeInterface $combiType */
    $combiType = $this->entity;
    $status = $combiType->save();

    $this->messenger()->addStatus($this->t('Saved the %label Combi field.', [
      '%label' => $combiType->label(),
    ]));

    $form_state->setRedirectUrl($combiType->toUrl('collection'));
    return $status;
  }

}
