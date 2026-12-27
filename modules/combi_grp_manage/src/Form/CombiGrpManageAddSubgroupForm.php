<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\combi_grp\Contract\CombiGrpHierarchyTableHelperInterface;
use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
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

  protected ?CombiGrpTypeInterface $combiGrpType = NULL;

  protected CombiGrpSettingsInterface $settings;

  protected CombiGrpTypeQuotaValidatorInterface $quotaValidator;

  protected CombiGrpHierarchyTableHelperInterface $tableHelper;

  public function __construct(
    CombiGrpSettingsInterface $settings,
    CombiGrpTypeQuotaValidatorInterface $quotaValidator,
    CombiGrpHierarchyTableHelperInterface $tableHelper,
  ) {
    $this->settings = $settings;
    $this->quotaValidator = $quotaValidator;
    $this->tableHelper = $tableHelper;
  }

  /**
   *
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(CombiGrpSettingsInterface::class),
      $container->get(CombiGrpTypeQuotaValidatorInterface::class),
      $container->get(CombiGrpHierarchyTableHelperInterface::class),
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
    $form_state->set('combi_grp_type', $combi_grp_type);
    if ($combi_grp_type === NULL) {
      return $form;
    }

    $rootLabel = new TranslatableMarkup('@label (Level 0 - Root)', ['@label' => $combi_grp_type->label()]);
    $form['#prefix'] = '<div id="combi-grp-add-subgroup-modal">';
    $form['#suffix'] = '</div>';
    $form += $this->buildSubgroupFields($combi_grp_type, $rootLabel);
    $form['actions'] = $this->buildModalActions();

    return $form;
  }

  /**
   *
   */
  public function subgroupExists(string $value): bool {
    return $this->combiGrpType !== NULL && isset($this->combiGrpType->getLevels()[$value]);
  }

  /**
   *
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    if ($this->combiGrpType === NULL) {
      return;
    }

    $parentSubgroup = (string) ($form_state->getValue('parent_group') ?: 'root');
    if (!$this->quotaValidator->canAddSubgroup($this->combiGrpType->id(), $parentSubgroup)) {
      $form_state->setErrorByName('parent_group', new TranslatableMarkup(
        'Cannot add another subgroup under this parent: the maximum nested depth or subgroup limit has been reached.'
      ));
    }
  }

  /**
   *
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if ($this->combiGrpType === NULL || !isset($form['#form_id'])) {
      return;
    }

    $label = trim((string) $form_state->getValue('label'));
    $machineName = (string) $form_state->getValue('machine_name');
    $newLevel = $this->appendSubgroupDefinition($label, $machineName, (string) $form_state->getValue('parent_group'));

    $this->messenger()->addStatus(new TranslatableMarkup('Created subgroup %label (Level @level).', [
      '%label' => $label,
      '@level' => $newLevel,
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
    $url = (new Url('entity.combi_grp.field_ui_fields', [
      'combi_grp_type' => $this->combiGrpType->id(),
    ]))->toString();
    $response->addCommand(new RedirectCommand($url));

    return $response;
  }

  /**
   *
   */
  private function buildSubgroupFields(CombiGrpTypeInterface $bundle, TranslatableMarkup $rootLabel): array {
    return [
      'label' => [
        '#type' => 'textfield',
        '#title' => new TranslatableMarkup('Label'),
        '#maxlength' => 255,
        '#required' => TRUE,
      ],
      'machine_name' => [
        '#type' => 'machine_name',
        '#maxlength' => 32,
        '#machine_name' => ['exists' => [$this, 'subgroupExists'], 'source' => ['label']],
        '#required' => TRUE,
      ],
      'parent_group' => [
        '#type' => 'select',
        '#title' => new TranslatableMarkup('Parent group'),
        '#options' => $this->tableHelper->buildSubgroupSelectOptions($bundle->getLevels(), $rootLabel),
        '#default_value' => 'root',
        '#required' => TRUE,
      ],
    ];
  }

  /**
   *
   */
  private function buildModalActions(): array {
    return [
      '#type' => 'actions',
      'submit' => [
        '#type' => 'submit',
        '#value' => new TranslatableMarkup('Save subgroup'),
        '#button_type' => 'primary',
        '#ajax' => ['callback' => '::ajaxSubmitCallback', 'wrapper' => 'combi-grp-add-subgroup-modal'],
      ],
    ];
  }

  /**
   *
   */
  private function appendSubgroupDefinition(string $label, string $machineName, string $parentKey): int {
    assert($this->combiGrpType !== NULL);
    $levels = $this->combiGrpType->getLevels();
    $hasParent = $parentKey !== 'root' && isset($levels[$parentKey]);
    $parentLevel = $hasParent ? $levels[$parentKey]->level : 0;

    $levels[$machineName] = new CombiGrpTypeLevelDefinition(
      level: $parentLevel + 1,
      label: $label,
      machineName: $machineName,
      parentLevel: $parentLevel,
      parentMachineName: $hasParent ? $parentKey : '',
      cardinality: $this->settings->getDefaultCardinality(),
    );

    $this->combiGrpType->setLevels(array_values($levels))->save();
    return $parentLevel + 1;
  }

}
