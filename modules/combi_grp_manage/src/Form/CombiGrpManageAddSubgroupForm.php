<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeQuotaValidatorInterface;
use Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\CloseModalDialogCommand;
use Drupal\Core\Ajax\RedirectCommand;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
final class CombiGrpManageAddSubgroupForm extends FormBase {

  private ?CombiGrpTypeInterface $combiGrpType = NULL;

  public function __construct(
    private readonly CombiGrpTypeQuotaValidatorInterface $quotaValidator,
  ) {}

  /**
   *
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(CombiGrpTypeQuotaValidatorInterface::class),
    );
  }

  /**
   *
   */
  public function getFormId(): string {
    return 'combi_grp_manage_add_subgroup_form';
  }

  /**
   *
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?CombiGrpTypeInterface $combi_grp_type = NULL): array {
    $this->combiGrpType = $combi_grp_type;
    if ($combi_grp_type === NULL) {
      return $form;
    }

    $form['#prefix'] = '<div id="combi-grp-add-subgroup-modal">';
    $form['#suffix'] = '</div>';

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => new TranslatableMarkup('Label'),
      '#maxlength' => 255,
      '#required' => TRUE,
    ];

    $form['machine_name'] = [
      '#type' => 'machine_name',
      '#maxlength' => 32,
      '#machine_name' => [
        'exists' => [$this, 'subgroupExists'],
        'source' => ['label'],
      ],
      '#required' => TRUE,
    ];

    $parentOptions = [
      'root' => new TranslatableMarkup('@label (Level 0 - Root)', [
        '@label' => $combi_grp_type->label(),
      ]),
    ];

    foreach ($combi_grp_type->getLevels() as $levelDef) {
      if ($levelDef->level === 0 || $levelDef->machineName === '') {
        continue;
      }
      $indent = str_repeat('— ', $levelDef->level);
      $parentOptions[$levelDef->machineName] = new TranslatableMarkup('@indent@label (Level @level)', [
        '@indent' => $indent,
        '@label' => $levelDef->label,
        '@level' => $levelDef->level,
      ]);
    }

    $form['parent_group'] = [
      '#type' => 'select',
      '#title' => new TranslatableMarkup('Parent group'),
      '#options' => $parentOptions,
      '#default_value' => 'root',
      '#required' => TRUE,
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => new TranslatableMarkup('Save subgroup'),
      '#button_type' => 'primary',
      '#ajax' => [
        'callback' => '::ajaxSubmitCallback',
        'wrapper' => 'combi-grp-add-subgroup-modal',
      ],
    ];

    return $form;
  }

  /**
   *
   */
  public function subgroupExists(string $value): bool {
    if ($this->combiGrpType === NULL) {
      return FALSE;
    }
    $levels = $this->combiGrpType->getLevels();
    return isset($levels[$value]);
  }

  /**
   *
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    if ($this->combiGrpType === NULL) {
      return;
    }

    $parentKey = (string) $form_state->getValue('parent_group');
    $parentLevel = 0;

    if ($parentKey !== 'root') {
      $levels = $this->combiGrpType->getLevels();
      if (isset($levels[$parentKey])) {
        $parentLevel = $levels[$parentKey]->level;
      }
    }

    if (!$this->quotaValidator->canAddSubgroupToLevel($this->combiGrpType->id(), $parentLevel)) {
      $form_state->setErrorByName('parent_group', new TranslatableMarkup(
        'Cannot add another subgroup under this parent: either the maximum nested depth or the maximum fields per group limit has been reached.'
      ));
    }
  }

  /**
   *
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if ($this->combiGrpType === NULL) {
      return;
    }

    $label = trim((string) $form_state->getValue('label'));
    $machineName = (string) $form_state->getValue('machine_name');
    $parentKey = (string) $form_state->getValue('parent_group');

    $levels = $this->combiGrpType->getLevels();
    $parentLevel = 0;
    $parentMachineName = '';

    if ($parentKey !== 'root' && isset($levels[$parentKey])) {
      $parentLevel = $levels[$parentKey]->level;
      $parentMachineName = $parentKey;
    }

    $levels[$machineName] = new CombiGrpTypeLevelDefinition(
      level: $parentLevel + 1,
      label: $label,
      machineName: $machineName,
      parentLevel: $parentLevel,
      parentMachineName: $parentMachineName,
    );

    $this->combiGrpType->setLevels(array_values($levels));
    $this->combiGrpType->save();

    $this->messenger()->addStatus(new TranslatableMarkup('Created subgroup %label (Level @level).', [
      '%label' => $label,
      '@level' => $parentLevel + 1,
    ]));

    $form_state->setRedirect('entity.combi_grp.field_ui_fields', [
      'combi_grp_type' => $this->combiGrpType->id(),
    ]);
  }

  /**
   *
   */
  public function ajaxSubmitCallback(array &$form, FormStateInterface $form_state): array|AjaxResponse {
    if ($form_state->hasAnyErrors() || $this->combiGrpType === NULL) {
      return $form;
    }

    $response = new AjaxResponse();
    $response->addCommand(new CloseModalDialogCommand());
    $url = Url::fromRoute('entity.combi_grp.field_ui_fields', [
      'combi_grp_type' => $this->combiGrpType->id(),
    ])->toString();
    $response->addCommand(new RedirectCommand($url));

    return $response;
  }

}
