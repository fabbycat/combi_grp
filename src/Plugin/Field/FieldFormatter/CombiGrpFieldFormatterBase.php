<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\Field\FieldFormatter;

use Drupal\combi_grp\CombiGrpFieldTreeManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Field\FormatterPluginManager;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\TypedData\TypedDataManagerInterface;
use Drupal\combi_grp\Field\CombiGrpSubfieldDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a base formatter for rendering hierarchical composite fields.
 *
 * @phpstan-consistent-constructor
 */
abstract class CombiGrpFieldFormatterBase extends FormatterBase implements ContainerFactoryPluginInterface {

  public function __construct(
    string $plugin_id,
    mixed $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    string $label,
    string $view_mode,
    array $third_party_settings,
    protected CombiGrpFieldTreeManagerInterface $treeManager,
    protected FormatterPluginManager $formatterManager,
    protected TypedDataManagerInterface $typedDataManager,
  ) {
    parent::__construct($plugin_id, $plugin_definition, $field_definition, $settings, $label, $view_mode, $third_party_settings);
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
      $configuration['label'],
      $configuration['view_mode'],
      $configuration['third_party_settings'],
      $container->get('combi_grp.tree_manager'),
      $container->get('plugin.manager.field.formatter'),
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
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $elements = [];
    $subfields = $this->resolveCombiGrpSubfieldDefinitions($this->fieldDefinition);
    if (empty($subfields)) {
      return $elements;
    }

    $trees = $this->treeManager->buildTreesFromList($items, $subfields);
    if (empty($trees)) {
      return $elements;
    }

    foreach ($trees as $delta => $tree) {
      $elements[$delta] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['nested-field-item']],
      ] + $this->renderTreeBranch($tree, $subfields, $items, $langcode);
    }

    return $elements;
  }

  /**
   * Recursively renders a tree branch and any nested subgroups.
   *
   * @param array<string, mixed> $tree
   *   The hydrated tree branch data.
   * @param array<string, array<string, mixed>> $subfields
   *   The expanded subfield definitions for this level.
   * @param \Drupal\Core\Field\FieldItemListInterface $items
   *   The parent field item list.
   * @param string $langcode
   *   The active language code.
   *
   * @return array<string, mixed>
   *   Render array for this branch.
   */
  protected function renderTreeBranch(
    array $tree,
    array $subfields,
    FieldItemListInterface $items,
    string $langcode,
  ): array {
    $build = [];

    uasort($subfields, static fn(array $a, array $b): int => ($a['display_weight'] ?? $a['weight'] ?? 0) <=> ($b['display_weight'] ?? $b['weight'] ?? 0));

    foreach ($subfields as $name => $subfield) {
      if (empty($tree[$name])) {
        continue;
      }

      if (($subfield['type'] ?? '') === 'combi_group' || (!empty($subfield['nested_subfields']) && is_array($subfield['nested_subfields']))) {
        if (empty($subfield['nested_subfields']) || !is_array($subfield['nested_subfields'])) {
          continue;
        }
        $build[$name] = [
          '#type' => 'fieldset',
          '#title' => $subfield['label'] ?? $name,
          '#attributes' => ['class' => ['nested-field-subgroup', 'nested-field-subgroup--' . $name]],
          '#weight' => $subfield['display_weight'] ?? $subfield['weight'] ?? 0,
        ];
        foreach ($tree[$name] as $subDelta => $childTree) {
          if (!is_array($childTree)) {
            continue;
          }
          $build[$name][$subDelta] = [
            '#type' => 'container',
            '#attributes' => ['class' => ['nested-field-subgroup-item']],
          ] + $this->renderTreeBranch($childTree, $subfield['nested_subfields'], $items, $langcode);
        }
        continue;
      }

      $formatterType = $subfield['formatter_type'] ?? 'hidden';
      if ($formatterType === 'hidden') {
        continue;
      }

      $subDef = $this->treeManager->createSubfieldStorageDefinition($name, $subfield)
        ->setTargetEntityTypeId($items->getEntity()->getEntityTypeId());

      /** @var \Drupal\Core\Field\FieldItemListInterface $subItems */
      $subItems = $this->typedDataManager->create($subDef, $tree[$name], $name, $items->getEntity()->getTypedData());
      if ($subDef instanceof CombiGrpSubfieldDefinition) {
        $subDef->setSubfieldItemList($subItems);
      }

      $formatter = $this->formatterManager->createInstance($formatterType, [
        'field_definition' => $subDef,
        'settings' => $subfield['formatter_settings'] ?? [],
        'label' => $subfield['label_display'] ?? 'above',
        'view_mode' => $this->viewMode,
        'third_party_settings' => [],
      ]);

      $entityId = $items->getEntity()->id() ?? 0;
      $formatter->prepareView([$entityId => $subItems]);
      $build[$name] = $formatter->view($subItems, $langcode);
      $build[$name]['#weight'] = $subfield['display_weight'] ?? $subfield['weight'] ?? 0;

    }

    return $build;
  }

}
