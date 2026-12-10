<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\Field\FieldWidget;

use Drupal\combi_grp\Field\CombiGrpSubfieldDefinition;
use Drupal\combi_grp\CombiGrpFieldTreeManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Field\WidgetPluginManager;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\TypedData\TypedDataManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a base widget for editing hierarchical composite fields.
 */
abstract class CombiGrpFieldWidgetBase extends WidgetBase implements ContainerFactoryPluginInterface {

  final public function __construct(
    string $plugin_id,
    mixed $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    array $third_party_settings,
    protected CombiGrpFieldTreeManagerInterface $treeManager,
    protected WidgetPluginManager $widgetManager,
    protected TypedDataManagerInterface $typedDataManager,
  ) {
    parent::__construct($plugin_id, $plugin_definition, $field_definition, $settings, $third_party_settings);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $plugin_id,
      $plugin_definition,
      $configuration['field_definition'],
      $configuration['settings'],
      $configuration['third_party_settings'],
      $container->get('combi_grp.tree_manager'),
      $container->get('plugin.manager.field.widget'),
      $container->get('typed_data_manager'),
    );
  }

  /**
   * Resolves normalized subfield definitions for a field definition.
   */
  abstract protected function resolveCombiGrpSubfieldDefinitions(FieldDefinitionInterface $field_definition): array;

  /**
   * {@inheritdoc}
   */
  public function form(FieldItemListInterface $items, array &$form, FormStateInterface $form_state, $get_delta = NULL): array {
    $subfields = $this->resolveCombiGrpSubfieldDefinitions($this->fieldDefinition);
    if (empty($subfields)) {
      return [];
    }

    $fieldName = $this->fieldDefinition->getName();
    $trees = $this->treeManager->buildTreesFromList($items, $subfields);
    if (empty($trees)) {
      $trees = [[]];
    }

    $elements = [
      '#type' => 'fieldset',
      '#title' => $this->fieldDefinition->getLabel(),
      '#tree' => TRUE,
    ];

    $entity = $items->getEntity();
    foreach ($trees as $delta => $treeData) {
      $baseParents = array_merge($form['#parents'], [$fieldName, $delta, 'subfields']);
      $elements[$delta] = [
        '#type' => 'container',
        '#tree' => TRUE,
        'subfields' => $this->buildSubfieldWidgets($subfields, $treeData, $baseParents, $entity, $form_state),
      ];
    }

    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    $subfields = $this->resolveCombiGrpSubfieldDefinitions($this->fieldDefinition);
    if (empty($subfields)) {
      return [];
    }

    $trees = [];
    foreach ($values as $delta => $deltaValues) {
      if (!is_numeric($delta) || empty($deltaValues['subfields']) || !is_array($deltaValues['subfields'])) {
        continue;
      }

      $tree = $this->massageBranchValues($subfields, $deltaValues['subfields'], $form, $form_state);
      if (!empty($tree)) {
        $trees[] = $tree;
      }
    }

    return $this->treeManager->flattenTreesToRows($trees, $subfields);
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    return $element;
  }

  /**
   * Recursively builds form widgets for top-level fields and nested subgroups.
   *
   * @param array<string, array<string, mixed>> $subfields
   *   The expanded subfield definitions at the current level.
   * @param array<string, mixed> $treeData
   *   The hydrated data tree for the current branch.
   * @param array<int|string, mixed> $baseParents
   *   The form #parents array leading to the current 'subfields' container.
   * @param \Drupal\Core\Entity\FieldableEntityInterface $entity
   *   The host entity being edited.
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The current form state.
   *
   * @return array<string, mixed>
   *   Render array of subfield widgets for this branch.
   */
  protected function buildSubfieldWidgets(
    array $subfields,
    array $treeData,
    array $baseParents,
    FieldableEntityInterface $entity,
    FormStateInterface $formState,
  ): array {
    $container = ['#tree' => TRUE];

    uasort($subfields, static fn(array $a, array $b): int => ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0));

    foreach ($subfields as $name => $subfield) {
      if (($subfield['type'] ?? '') === 'combi_group' || (!empty($subfield['nested_subfields']) && is_array($subfield['nested_subfields']))) {
        if (empty($subfield['nested_subfields']) || !is_array($subfield['nested_subfields'])) {
          continue;
        }
        $cardinality = (int) ($subfield['cardinality'] ?? 1);
        $existingItems = $treeData[$name] ?? [];
        $itemCount = max(1, count($existingItems));
        if ($cardinality > 0) {
          $itemCount = min($itemCount, $cardinality);
        }

        $container[$name] = [
          '#type' => 'details',
          '#title' => $subfield['label'] ?? $name,
          '#open' => TRUE,
          '#tree' => TRUE,
          '#weight' => $subfield['weight'] ?? 0,
        ];

        for ($subDelta = 0; $subDelta < $itemCount; $subDelta++) {
          $childParents = array_merge($baseParents, [$name, $subDelta, 'subfields']);
          $container[$name][$subDelta] = [
            '#type' => 'container',
            '#tree' => TRUE,
            'subfields' => $this->buildSubfieldWidgets(
              $subfield['nested_subfields'],
              $existingItems[$subDelta] ?? [],
              $childParents,
              $entity,
              $formState
            ),
          ];
        }
        continue;
      }

      $subDef = $this->treeManager->createSubfieldStorageDefinition($name, $subfield)
        ->setTargetEntityTypeId($entity->getEntityTypeId());
      $fieldValues = $treeData[$name] ?? [];

      /** @var \Drupal\Core\Field\FieldItemListInterface $subItems */
      $subItems = $this->typedDataManager->create($subDef, $fieldValues, $name, $entity->getTypedData());
      if ($subDef instanceof CombiGrpSubfieldDefinition) {
        $subDef->setSubfieldItemList($subItems);
      }

      $widget = $this->widgetManager->createInstance($subfield['widget_type'], [
        'field_definition' => $subDef,
        'settings' => $subfield['widget_settings'] ?? [],
        'third_party_settings' => [],
      ]);

      $subForm = ['#parents' => $baseParents];
      $container[$name] = $widget->form($subItems, $subForm, $formState);
      $container[$name]['#weight'] = $subfield['weight'] ?? 0;
    }

    return $container;
  }

  /**
   * Recursively extracts and normalises submitted values for nested subgroups.
   *
   * @param array<string, array<string, mixed>> $subfields
   *   The expanded subfield definitions at the current level.
   * @param array<string, mixed> $submittedSubfields
   *   The submitted form values for this branch.
   * @param array<string, mixed> $form
   *   The complete form structure.
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The current form state.
   *
   * @return array<string, mixed>
   *   Normalised tree branch values ready for flattenTreesToRows().
   */
  protected function massageBranchValues(
    array $subfields,
    array $submittedSubfields,
    array $form,
    FormStateInterface $formState,
  ): array {
    $branch = [];

    foreach ($subfields as $name => $subfield) {
      if (!isset($submittedSubfields[$name])) {
        continue;
      }

      if (($subfield['type'] ?? '') === 'combi_group' || (!empty($subfield['nested_subfields']) && is_array($subfield['nested_subfields']))) {
        if (!empty($subfield['nested_subfields']) && is_array($subfield['nested_subfields']) && is_array($submittedSubfields[$name])) {
          foreach ($submittedSubfields[$name] as $subDelta => $groupItem) {
            if (!is_numeric($subDelta) || empty($groupItem['subfields']) || !is_array($groupItem['subfields'])) {
              continue;
            }
            $childBranch = $this->massageBranchValues(
              $subfield['nested_subfields'],
              $groupItem['subfields'],
              $form,
              $formState
            );
            if (!empty($childBranch)) {
              $branch[$name][] = $childBranch;
            }
          }
        }
        continue;
      }

      $subDef = $this->treeManager->createSubfieldStorageDefinition($name, $subfield);
      $widget = $this->widgetManager->createInstance($subfield['widget_type'], [
        'field_definition' => $subDef,
        'settings' => $subfield['widget_settings'] ?? [],
        'third_party_settings' => [],
      ]);

      $massaged = $widget->massageFormValues($submittedSubfields[$name], $form, $formState);
      /** @var \Drupal\Core\Field\FieldItemListInterface $subItems */
      $subItems = $this->typedDataManager->create($subDef, [], $name);
      $subItems->setValue($massaged);
      $subItems->filterEmptyItems();
      $branch[$name] = $subItems->getValue();
    }

    return $branch;
  }

}
