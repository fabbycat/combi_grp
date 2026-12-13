<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition;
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

    $levels = $bundle->getLevels();
    if ($levels === []) {
      $levels = [1 => new CombiGrpTypeLevelDefinition(level: 1, label: 'Wrapper Level 1')];
    }

    $levelCount = $form_state->get('level_count');
    if ($levelCount === NULL) {
      $levelCount = count($levels);
      $form_state->set('level_count', $levelCount);
    }

    $form['levels_wrapper'] = [
      '#type' => 'fieldset',
      '#title' => new TranslatableMarkup('Internal Hierarchy Levels'),
      '#description' => new TranslatableMarkup('Define the nested wrapper levels inside this bundle (e.g. Level 1 Section, Level 2 Row, Level 3 Item).'),
      '#prefix' => '<div id="combi-grp-levels-wrapper">',
      '#suffix' => '</div>',
    ];

    $form['levels_wrapper']['levels'] = [
      '#type' => 'table',
      '#header' => [
        new TranslatableMarkup('Level'),
        new TranslatableMarkup('Wrapper Label'),
        new TranslatableMarkup('Max Items (-1 = Unlimited)'),
      ],
    ];

    for ($i = 1; $i <= $levelCount; $i++) {
      $existing = $levels[$i] ?? new CombiGrpTypeLevelDefinition(level: $i, label: "Level $i");

      $form['levels_wrapper']['levels'][$i]['level'] = [
        '#type' => 'value',
        '#value' => $i,
        'display' => [
          '#markup' => (string) new TranslatableMarkup('Level @num', ['@num' => $i]),
        ],
      ];

      $form['levels_wrapper']['levels'][$i]['label'] = [
        '#type' => 'textfield',
        '#title' => new TranslatableMarkup('Level @num label', ['@num' => $i]),
        '#title_display' => 'invisible',
        '#default_value' => $existing->label,
        '#required' => TRUE,
      ];

      $form['levels_wrapper']['levels'][$i]['cardinality'] = [
        '#type' => 'number',
        '#title' => new TranslatableMarkup('Level @num cardinality', ['@num' => $i]),
        '#title_display' => 'invisible',
        '#default_value' => $existing->cardinality,
        '#min' => -1,
      ];
    }

    $maxNested = (int) ($this->config('combi_grp.settings')->get('max_nested_groups') ?? 0);
    $canAddMore = $maxNested === 0 || $levelCount < $maxNested;

    if ($canAddMore) {
      $form['levels_wrapper']['add_level'] = [
        '#type' => 'submit',
        '#value' => new TranslatableMarkup('Add another level'),
        '#submit' => ['::addLevelSubmit'],
        '#limit_validation_errors' => [],
        '#ajax' => [
          'callback' => '::levelsAjaxCallback',
          'wrapper' => 'combi-grp-levels-wrapper',
        ],
      ];
    }

    if ($levelCount > 1) {
      $form['levels_wrapper']['remove_level'] = [
        '#type' => 'submit',
        '#value' => new TranslatableMarkup('Remove last level'),
        '#submit' => ['::removeLevelSubmit'],
        '#limit_validation_errors' => [],
        '#ajax' => [
          'callback' => '::levelsAjaxCallback',
          'wrapper' => 'combi-grp-levels-wrapper',
        ],
      ];
    }

    if ($levelCount > 1) {
      $form['levels_wrapper']['remove_level'] = [
        '#type' => 'submit',
        '#value' => new TranslatableMarkup('Remove last level'),
        '#submit' => ['::removeLevelSubmit'],
        '#limit_validation_errors' => [],
        '#ajax' => [
          'callback' => '::levelsAjaxCallback',
          'wrapper' => 'combi-grp-levels-wrapper',
        ],
      ];
    }

    return $this->protectBundleIdElement($form);
  }

  /**
   *
   */
  public function addLevelSubmit(array &$form, FormStateInterface $form_state): void {
    $count = (int) $form_state->get('level_count');
    $maxNested = (int) ($this->config('combi_grp.settings')->get('max_nested_groups') ?? 0);

    if ($maxNested === 0 || $count < $maxNested) {
      $form_state->set('level_count', $count + 1);
    }
    $form_state->setRebuild();
  }

  /**
   *
   */
  public function removeLevelSubmit(array &$form, FormStateInterface $form_state): void {
    $count = (int) $form_state->get('level_count');
    if ($count > 1) {
      $form_state->set('level_count', $count - 1);
    }
    $form_state->setRebuild();
  }

  /**
   *
   */
  public function levelsAjaxCallback(array &$form, FormStateInterface $form_state): array {
    return $form['levels_wrapper'];
  }

  /**
   *
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeInterface $bundle */
    $bundle = $this->entity;

    $rawLevels = (array) $form_state->getValue('levels');
    $definitions = [];
    foreach ($rawLevels as $index => $row) {
      $levelNum = (int) ($row['level'] ?? $index);
      $definitions[] = new CombiGrpTypeLevelDefinition(
        level: $levelNum,
        label: trim((string) ($row['label'] ?? "Level $levelNum")),
        cardinality: (int) ($row['cardinality'] ?? -1),
      );
    }

    $bundle->setLevels($definitions);
    $status = parent::save($form, $form_state);

    $this->messenger()->addStatus(new TranslatableMarkup('Saved Combi Group Type %label.', [
      '%label' => $bundle->label(),
    ]));

    $form_state->setRedirectUrl($bundle->toUrl('collection'));
    return $status;
  }

}
