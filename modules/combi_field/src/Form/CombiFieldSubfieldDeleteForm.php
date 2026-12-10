<?php

declare(strict_types=1);

namespace Drupal\combi_field\Form;

use Drupal\combi_field\CombiFieldTypeInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Confirmation form for removing a subfield from a CombiFieldType entity.
 */
final class CombiFieldSubfieldDeleteForm extends ConfirmFormBase {

  /**
   * The Combi field configuration entity being modified.
   *
   * @var \Drupal\combi_field\CombiFieldTypeInterface|null
   */
  protected ?CombiFieldTypeInterface $combiFieldType = NULL;

  /**
   * The subfield configuration array scheduled for deletion.
   *
   * @var array|null
   */
  protected ?array $subfield = NULL;

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'combi_field_subfield_delete_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?CombiFieldTypeInterface $combi_field_type = NULL, ?string $subfield = NULL): array {
    $this->combiFieldType = $combi_field_type;
    $this->subfield = ($combi_field_type && $subfield !== NULL)
      ? $combi_field_type->getSubfield($subfield)
      : NULL;

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    return $this->t('Are you sure you want to delete the subfield %label?', [
      '%label' => $this->subfield['label'] ?? '',
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return Url::fromRoute('combi_field.manage_fields', [
      'combi_field_type' => $this->combiFieldType?->id(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if ($this->combiFieldType && $this->subfield) {
      $this->combiFieldType->removeSubfield($this->subfield['name'])->save();
      $this->messenger()->addStatus($this->t('The subfield %label has been deleted.', [
        '%label' => $this->subfield['label'],
      ]));
    }
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
