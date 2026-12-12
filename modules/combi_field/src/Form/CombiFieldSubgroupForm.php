<?php

declare(strict_types=1);

namespace Drupal\combi_field\Form;

use Drupal\combi_field\CombiFieldManagerInterface;
use Drupal\combi_field\CombiFieldTypeInterface;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\CloseModalDialogCommand;
use Drupal\Core\Ajax\RedirectCommand;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Modal form for adding an inline subgroup wrapper to a Combi field.
 */
final class CombiFieldSubgroupForm extends FormBase {

  public function __construct(
    protected CombiFieldManagerInterface $combiFieldManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('combi_field.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'combi_field_subgroup_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?CombiFieldTypeInterface $combi_field_type = NULL): array {
    if (!$combi_field_type) {
      return $form;
    }

    $form_state->set('combi_field_type', $combi_field_type);
    $parentPath = (string) $this->getRequest()->query->get('parent', '');
    $form_state->set('parent_path', $parentPath);

    $form['subgroup_type'] = [
      '#type' => 'radios',
      '#title' => $this->t('Subgroup type'),
      '#options' => [
        'basic_group' => $this->t('Basic Group'),
      ],
      '#default_value' => 'basic_group',
      '#required' => TRUE,
      'basic_group' => [
        '#description' => $this->t('Groups nested subfields together inside a standard fieldset container.'),
      ],
    ];

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#required' => TRUE,
    ];

    $form['name'] = [
      '#type' => 'machine_name',
      '#title' => $this->t('Machine name'),
      '#maxlength' => 16,
      '#machine_name' => [
        'exists' => [$this, 'subgroupExists'],
        'source' => ['label'],
      ],
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save subgroup'),
      '#button_type' => 'primary',
      '#ajax' => [
        'callback' => '::ajaxSubmitModal',
      ],
    ];

    return $form;
  }

  /**
   * Machine-name existence callback for the subgroup machine_name element.
   */
  public function subgroupExists(string $value): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    /** @var \Drupal\combi_field\CombiFieldTypeInterface $combiType */
    $combiType = $form_state->get('combi_field_type');
    $parentPath = (string) $form_state->get('parent_path');

    $this->combiFieldManager->addSubfield(
      (string) $combiType->id(),
      (string) $form_state->getValue('name'),
      'combi_group',
      [
        'label' => (string) $form_state->getValue('label'),
        'group_style' => (string) $form_state->getValue('subgroup_type'),
      ],
      $parentPath,
    );

    $this->messenger()->addStatus($this->t('Added subgroup %label.', [
      '%label' => $form_state->getValue('label'),
    ]));
    $form_state->setRedirect('combi_field.manage_fields', [
      'combi_field_type' => $combiType->id(),
    ]);
  }

  /**
   * Closes the modal dialog and refreshes the Manage Fields page on submit.
   */
  public function ajaxSubmitModal(array &$form, FormStateInterface $form_state): array|AjaxResponse {
    if ($form_state->hasAnyErrors()) {
      return $form;
    }

    /** @var \Drupal\combi_field\CombiFieldTypeInterface $combiType */
    $combiType = $form_state->get('combi_field_type');
    $url = Url::fromRoute('combi_field.manage_fields', [
      'combi_field_type' => $combiType->id(),
    ])->toString();

    $response = new AjaxResponse();
    $response->addCommand(new CloseModalDialogCommand());
    $response->addCommand(new RedirectCommand($url));
    return $response;
  }

}
