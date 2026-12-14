<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 *
 */
final class CombiGrpManageDeleteSubgroupForm extends ConfirmFormBase {

  private ?CombiGrpTypeInterface $combiGrpType = NULL;
  private string $subgroupName = '';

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
  public function getCancelUrl(): Url {
    return Url::fromRoute('entity.combi_grp.field_ui_fields', [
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
    if ($this->combiGrpType === NULL || $this->subgroupName === '') {
      return;
    }

    $levels = $this->combiGrpType->getLevels();
    if (isset($levels[$this->subgroupName])) {
      $deletedLabel = $levels[$this->subgroupName]->label;
      // Remove the subgroup and any nested child subgroups under it.
      $toRemove = [$this->subgroupName];
      $changed = TRUE;
      while ($changed) {
        $changed = FALSE;
        foreach ($levels as $key => $def) {
          if (!in_array($key, $toRemove, TRUE) && in_array($def->parentMachineName, $toRemove, TRUE)) {
            $toRemove[] = $key;
            $changed = TRUE;
          }
        }
      }

      foreach ($toRemove as $key) {
        unset($levels[$key]);
      }

      $this->combiGrpType->setLevels(array_values($levels));
      $this->combiGrpType->save();

      $this->messenger()->addStatus(new TranslatableMarkup('Deleted subgroup %label.', [
        '%label' => $deletedLabel,
      ]));
    }

    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
