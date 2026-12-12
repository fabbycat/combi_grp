<?php

declare(strict_types=1);

namespace Drupal\combi_field\Form;

use Drupal\combi_field\CombiFieldTypeInterface;
use Drupal\combi_field\Service\CombiFieldManageFieldsTableBuilderInterface;
use Drupal\combi_grp\CombiGrpFieldWizardBuilderInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists and manages subfields attached to a CombiFieldType entity.
 */
final class CombiFieldManageFieldsForm extends FormBase {

  public function __construct(
    protected CombiGrpFieldWizardBuilderInterface $wizardBuilder,
    protected CombiFieldManageFieldsTableBuilderInterface $tableBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('combi_grp.wizard_builder'),

      $container->get('combi_field.manage_fields_table_builder'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'combi_field_manage_fields_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?CombiFieldTypeInterface $combi_field_type = NULL): array {
    if (!$combi_field_type) {
      return $form;
    }

    $form['#attached']['library'][] = 'core/drupal.dialog.ajax';
    $form['#attached']['library'][] = 'field_ui/drupal.field_ui';
    $form['#attached']['library'][] = 'field_ui/drupal.field_ui.manage_fields';
    $this->wizardBuilder->attachCategoryLibraries($form);

    $form['fields'] = $this->tableBuilder->buildTable($combi_field_type);

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {}

}
