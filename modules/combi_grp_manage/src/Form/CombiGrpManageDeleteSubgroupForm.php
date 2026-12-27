<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\combi_grp\Contract\CombiGrpTreeBuilderInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
final class CombiGrpManageDeleteSubgroupForm extends ConfirmFormBase {

  protected ?CombiGrpTypeInterface $combiGrpType = NULL;

  protected string $subgroupName = '';

  protected CombiGrpTreeBuilderInterface $treeBuilder;

  public function __construct(
    CombiGrpTreeBuilderInterface $treeBuilder,
  ) {
    $this->treeBuilder = $treeBuilder;
  }

  /**
   *
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(CombiGrpTreeBuilderInterface::class),
    );
  }

  /**
   *
   */
  public function getFormId(): string {
    return 'combi_grp_manage_delete_subgroup_form';
  }

  /**
   *
   */
  public function getQuestion(): TranslatableMarkup {
    $levels = $this->combiGrpType?->getLevels() ?? [];
    $label = isset($levels[$this->subgroupName]) ? $levels[$this->subgroupName]->label : $this->subgroupName;

    return new TranslatableMarkup('Are you sure you want to delete the subgroup %label?', [
      '%label' => $label,
    ]);
  }

  /**
   *
   */
  public function getDescription(): TranslatableMarkup {
    if ($this->combiGrpType === NULL || $this->subgroupName === '') {
      return parent::getDescription();
    }

    $descendants = $this->treeBuilder->getDescendantDefinitions($this->combiGrpType->getLevels(), $this->subgroupName);
    if ($descendants !== []) {
      $labels = array_map(static fn($def): string => $def->label, $descendants);
      return new TranslatableMarkup('Deleting this subgroup will also remove @count nested descendant subgroup(s): %list. This action cannot be undone.', [
        '@count' => count($descendants),
        '%list' => implode(', ', $labels),
      ]);
    }

    return parent::getDescription();
  }

  /**
   *
   */
  public function getCancelUrl(): Url {
    return new Url('entity.combi_grp.field_ui_fields', [
      'combi_grp_type' => $this->combiGrpType?->id() ?? '',
    ]);
  }

  /**
   *
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?CombiGrpTypeInterface $combi_grp_type = NULL, string $subgroup = ''): array {
    $this->combiGrpType = $combi_grp_type;
    $this->subgroupName = $subgroup;
    return parent::buildForm($form, $form_state);
  }

  /**
   *
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if ($this->combiGrpType === NULL || $this->subgroupName === '' || !isset($form['#form_id'])) {
      return;
    }

    $levels = $this->combiGrpType->getLevels();
    if (isset($levels[$this->subgroupName])) {
      $deletedLabel = $levels[$this->subgroupName]->label;

      foreach ($this->treeBuilder->getDescendantDefinitions($levels, $this->subgroupName) as $descendant) {
        unset($levels[$descendant->machineName]);
      }
      unset($levels[$this->subgroupName]);

      $this->combiGrpType->setLevels(array_values($levels));
      $this->combiGrpType->save();

      $this->messenger()->addStatus(new TranslatableMarkup('Deleted subgroup %label.', [
        '%label' => $deletedLabel,
      ]));
    }

    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
