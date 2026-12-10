<?php

declare(strict_types=1);

namespace Drupal\combi_grp;

use Drupal\Core\Field\FieldTypeCategoryManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 *
 */
final class CombiGrpFieldWizardBuilder implements CombiGrpFieldWizardBuilderInterface {

  use StringTranslationTrait;

  public function __construct(
    protected FieldTypeCategoryManagerInterface $categoryManager,
  ) {}

  /**
   *
   */
  public function attachCategoryLibraries(array &$form): void {
    foreach ($this->categoryManager->getDefinitions() as $catId => $catDef) {
      if ($catId === FieldTypeCategoryManagerInterface::FALLBACK_CATEGORY) {
        foreach ($catDef['libraries'] ?? [] as $library) {
          $form['#attached']['library'][] = $library;
        }
        continue;
      }
      $libraries = $this->categoryManager->createInstance($catId)->getLibraries() ?? [];
      foreach ($libraries as $library) {
        $form['#attached']['library'][] = $library;
      }
    }
  }

  /**
   *
   */
  public function buildCategoryCards(array $allowedDefinitions, string $submitCallback, string $ajaxCallback, string $wrapperId): array {
    $categories = $this->categoryManager->getDefinitions();
    $groupedCards = [];

    foreach ($allowedDefinitions as $pluginId => $definition) {
      $catId = $definition['category'] ?? 'general';
      if (isset($categories[$catId]) && $catId !== 'general') {
        $catPlugin = $this->categoryManager->createInstance($catId);
        $groupedCards['cat_' . $catId] = [
          'label' => $catPlugin->getLabel(),
          'description' => $catPlugin->getDescription(),
          'category_id' => $catId,
          'field_type_id' => NULL,
          'weight' => $catPlugin->getWeight(),
        ];
      }
      else {
        $groupedCards['type_' . $pluginId] = [
          'label' => $definition['label'],
          'description' => $definition['description'] ?? '',
          'category_id' => NULL,
          'field_type_id' => $pluginId,
          'weight' => $definition['weight'] ?? 0,
        ];
      }
    }

    uasort($groupedCards, static fn(array $a, array $b): int => $a['weight'] <=> $b['weight']);

    $cards = [
      '#type' => 'container',
      '#attributes' => ['class' => ['field-ui-new-storage-type', 'add-field-container']],
    ];

    foreach ($groupedCards as $key => $card) {
      $rawIconId = $card['category_id'] ?? str_replace(':', '-', (string) $card['field_type_id']);
      $iconClass = $rawIconId === 'media'
        ? 'field-icon-field-uientity-referencemedia'
        : 'field-icon-' . $rawIconId;

      $descText = is_array($card['description'])
        ? implode(' ', array_map('strval', $card['description']))
        : (string) $card['description'];

      $cards[$key] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['field-option']],
      ];

      $cards[$key]['thumb'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['field-option__thumb']],
        'icon' => [
          '#type' => 'container',
          '#attributes' => ['class' => ['field-option__icon', $iconClass]],
        ],
      ];

      $cards[$key]['words'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['field-option__words']],
        'title' => [
          '#type' => 'submit',
          '#name' => 'select_' . $key,
          '#value' => $card['label'],
          '#category_id' => $card['category_id'],
          '#field_type_id' => $card['field_type_id'],
          '#limit_validation_errors' => [],
          '#submit' => [$submitCallback],
          '#ajax' => [
            'callback' => $ajaxCallback,
            'wrapper' => $wrapperId,
          ],
          '#attributes' => ['class' => ['field-option__button', 'button--link']],
        ],
        'description' => [
          '#markup' => '<div class="field-option__description">' . $descText . '</div>',
        ],
      ];
    }

    return $cards;
  }

}
