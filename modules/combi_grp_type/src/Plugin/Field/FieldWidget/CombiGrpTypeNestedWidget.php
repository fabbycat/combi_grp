<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Plugin\Field\FieldWidget;

use Drupal\Core\Entity\RevisionableInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
#[FieldWidget(
  id: 'combi_grp_nested_widget',
  label: new TranslatableMarkup('Combi Group Nested Tree'),
  field_types: ['combi_grp_ref'],
)]
final class CombiGrpTypeNestedWidget extends WidgetBase implements ContainerFactoryPluginInterface {

  public function __construct(
    string $plugin_id,
    mixed $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    array $third_party_settings,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly CombiGrpTypeLevelResolverInterface $levelResolver,
    private readonly ConfigFactoryInterface $configFactory,
  ) {
    parent::__construct($plugin_id, $plugin_definition, $field_definition, $settings, $third_party_settings);
  }

  /**
   *
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $plugin_id,
      $plugin_definition,
      $configuration['field_definition'],
      $configuration['settings'],
      $configuration['third_party_settings'],
      $container->get(EntityTypeManagerInterface::class),
      $container->get(CombiGrpTypeLevelResolverInterface::class),
      $container->get(ConfigFactoryInterface::class),
    );
  }

  /**
   *
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $fieldName = $this->fieldDefinition->getName();
    $wrapperId = 'combi-grp-widget-' . $fieldName . '-' . $delta;
    $targetBundles = (array) ($this->getFieldSetting('handler_settings')['target_bundles'] ?? []);
    $bundleId = (string) reset($targetBundles);

    if ($bundleId === '') {
      $allBundles = $this->entityTypeManager->getStorage('combi_grp_type')->loadMultiple();
      $bundleId = $allBundles !== [] ? (string) array_key_first($allBundles) : '';
    }

    $bundle = $bundleId !== '' ? $this->entityTypeManager->getStorage('combi_grp_type')->load($bundleId) : NULL;
    if (!$bundle instanceof CombiGrpTypeInterface) {
      return $element;
    }

    $stateKey = ['combi_grp_widget', $fieldName, $delta];
    $treeState = $form_state->get($stateKey);

    if ($treeState === NULL) {
      $rootEntity = $items[$delta]->entity ?? $this->createStubEntity($bundleId, 'root', 0);
      $treeState = $this->hydrateTreeState($rootEntity, $bundle);
      $form_state->set($stateKey, $treeState);
    }

    $element['#type'] = 'details';
    $element['#title'] = new TranslatableMarkup('@label #@num', [
      '@label' => $bundle->label(),
      '@num' => $delta + 1,
    ]);
    $element['#open'] = TRUE;
    $element['#prefix'] = '<div id="' . $wrapperId . '">';
    $element['#suffix'] = '</div>';

    $element['tree'] = $this->buildNodeForm(
      nodeState: $treeState,
      bundle: $bundle,
      parents: array_merge($element['#field_parents'] ?? [], [$fieldName, $delta, 'tree']),
      wrapperId: $wrapperId,
      stateKey: $stateKey,
      nodePath: [],
      form: $form,
      form_state: $form_state,
    );

    return $element;
  }

  /**
   *
   */
  private function buildNodeForm(
    array $nodeState,
    CombiGrpTypeInterface $bundle,
    array $parents,
    string $wrapperId,
    array $stateKey,
    array $nodePath,
    array &$form,
    FormStateInterface $form_state,
  ): array {
    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface $entity */
    $entity = $nodeState['entity'];
    $subgroupName = $entity->getSubgroup();
    $level = $entity->getLevel();

    $container = [
      '#type' => 'container',
      '#parents' => $parents,
      '#attributes' => ['class' => ['combi-grp-node-wrapper', 'combi-grp-level-' . $level]],
    ];

    $container['weight'] = [
      '#type' => 'hidden',
      '#default_value' => $entity->getWeight(),
    ];

    // 1. Render active fields belonging to this subgroup using its EntityFormDisplay.
    $formDisplay = EntityFormDisplay::collectRenderDisplay($entity, 'default');
    $activeFieldNames = $this->levelResolver->getFieldNamesForSubgroup($bundle->id(), $subgroupName);

    // Hide editorial base fields (revision log, author, status) inside nested inline subforms.
    foreach (['revision_log_message', 'revision_log', 'uid', 'created', 'status', 'weight', 'langcode'] as $baseComponent) {
      $formDisplay->removeComponent($baseComponent);
    }

    // Remove fields belonging to other subgroups, and ensure active fields for this subgroup
    // are enabled with their default widget even if form display hasn't been resaved yet.
    foreach (array_keys($formDisplay->getComponents()) as $componentName) {
      if (str_starts_with($componentName, 'field_') && !in_array($componentName, $activeFieldNames, TRUE)) {
        $formDisplay->removeComponent($componentName);
      }
    }

    foreach ($activeFieldNames as $activeField) {
      if ($formDisplay->getComponent($activeField) === NULL) {
        $formDisplay->setComponent($activeField, []);
      }
    }

    $container['fields'] = [
      '#type' => 'container',
      '#parents' => array_merge($parents, ['fields']),
    ];
    $formDisplay->buildForm($entity, $container['fields'], $form_state);

    // 2. Render nested child subgroups defined under this subgroup.
    $maxNested = (int) ($this->configFactory->get('combi_grp.settings')->get('max_nested_groups') ?? 0);
    $canNestDeeper = $maxNested === 0 || ($level + 1) <= $maxNested;

    if ($canNestDeeper) {
      $childDefinitions = $this->getDirectChildDefinitions($bundle, $subgroupName);
      $container['children'] = [
        '#type' => 'container',
        '#parents' => array_merge($parents, ['children']),
      ];

      foreach ($childDefinitions as $childDef) {
        $childKey = $childDef->machineName;
        $instances = $nodeState['children'][$childKey] ?? [];

        $container['children'][$childKey] = [
          '#type' => 'fieldset',
          '#title' => new TranslatableMarkup('@label (Level @level)', [
            '@label' => $childDef->label,
            '@level' => $childDef->level,
          ]),
          '#parents' => array_merge($parents, ['children', $childKey]),
        ];

        foreach ($instances as $idx => $childState) {
          $childNodePath = array_merge($nodePath, ['children', $childKey, $idx]);
          $childParents = array_merge($parents, ['children', $childKey, $idx]);

          $container['children'][$childKey][$idx] = [
            '#type' => 'details',
            '#title' => new TranslatableMarkup('@label #@num', [
              '@label' => $childDef->label,
              '@num' => $idx + 1,
            ]),
            '#open' => TRUE,
          ];

          $container['children'][$childKey][$idx]['item'] = $this->buildNodeForm(
            nodeState: $childState,
            bundle: $bundle,
            parents: array_merge($childParents, ['item']),
            wrapperId: $wrapperId,
            stateKey: $stateKey,
            nodePath: $childNodePath,
            form: $form,
            form_state: $form_state,
          );

          $container['children'][$childKey][$idx]['remove'] = [
            '#type' => 'submit',
            '#name' => 'remove_' . implode('_', array_merge($stateKey, $childNodePath)),
            '#value' => new TranslatableMarkup('Remove @label #@num', [
              '@label' => $childDef->label,
              '@num' => $idx + 1,
            ]),
            '#submit' => [[static::class, 'removeSubgroupSubmit']],
            '#limit_validation_errors' => [],
            '#combi_state_key' => $stateKey,
            '#combi_node_path' => $childNodePath,
            '#ajax' => [
              'callback' => [static::class, 'ajaxRefreshCallback'],
              'wrapper' => $wrapperId,
            ],
          ];
        }

        $withinCardinality = $childDef->cardinality < 0 || count($instances) < $childDef->cardinality;
        if ($withinCardinality) {
          $addPath = array_merge($nodePath, ['children', $childKey]);
          $container['children'][$childKey]['add_more'] = [
            '#type' => 'submit',
            '#name' => 'add_' . implode('_', array_merge($stateKey, $addPath)),
            '#value' => new TranslatableMarkup('+ Add @label', ['@label' => $childDef->label]),
            '#submit' => [[static::class, 'addSubgroupSubmit']],
            '#limit_validation_errors' => [],
            '#combi_state_key' => $stateKey,
            '#combi_bundle' => $bundle->id(),
            '#combi_subgroup' => $childKey,
            '#combi_level' => $childDef->level,
            '#combi_add_path' => $addPath,
            '#ajax' => [
              'callback' => [static::class, 'ajaxRefreshCallback'],
              'wrapper' => $wrapperId,
            ],
          ];
        }
      }
    }

    return $container;
  }

  /**
   *
   */
  public static function addSubgroupSubmit(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    $stateKey = $trigger['#combi_state_key'];
    $addPath = $trigger['#combi_add_path'];
    $treeState = $form_state->get($stateKey);

    $existing = NestedArray::getValue($treeState, $addPath) ?? [];
    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface $stub */
    $stub = \Drupal::entityTypeManager()->getStorage('combi_grp')->create([
      'type' => $trigger['#combi_bundle'],
      'subgroup' => $trigger['#combi_subgroup'],
      'level' => $trigger['#combi_level'],
      'weight' => count($existing),
    ]);

    $existing[] = [
      'entity' => $stub,
      'children' => [],
    ];

    NestedArray::setValue($treeState, $addPath, $existing);
    $form_state->set($stateKey, $treeState);
    $form_state->setRebuild();
  }

  /**
   *
   */
  public static function removeSubgroupSubmit(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    $stateKey = $trigger['#combi_state_key'];
    $nodePath = $trigger['#combi_node_path'];
    $treeState = $form_state->get($stateKey);
    $index = array_pop($nodePath);
    $siblings = NestedArray::getValue($treeState, $nodePath) ?? [];
    if (isset($siblings[$index]['entity']) && !$siblings[$index]['entity']->isNew()) {
      $treeState['deleted'][] = $siblings[$index]['entity'];
    }
    unset($siblings[$index]);
    NestedArray::setValue($treeState, $nodePath, array_values($siblings));
    $form_state->set($stateKey, $treeState);
    $form_state->setRebuild();
  }

  /**
   *
   */
  public static function ajaxRefreshCallback(array &$form, FormStateInterface $form_state): array {
    $trigger = $form_state->getTriggeringElement();
    $parents = array_slice($trigger['#array_parents'], 0, 3);
    return NestedArray::getValue($form, $parents);
  }

  /**
   *
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    $formObject = $form_state->getFormObject();
    if (!$formObject instanceof EntityFormInterface) {
      return [];
    }

    $fieldName = $this->fieldDefinition->getName();
    $host = $formObject->getEntity();
    $isNewRevision = $host instanceof RevisionableInterface && $host->isNewRevision();
    $massaged = [];
    foreach ($values as $delta => $deltaValues) {
      $stateKey = ['combi_grp_widget', $fieldName, $delta];
      $treeState = $form_state->get($stateKey);
      if (!is_array($treeState) || !isset($treeState['entity'])) {
        continue;
      }
      if (!empty($treeState['deleted'])) {
        $this->entityTypeManager->getStorage('combi_grp')->delete($treeState['deleted']);
      }
      $rootEntity = $this->extractAndSaveBranch(
        nodeState: $treeState,
        submittedValues: $deltaValues['tree'] ?? [],
        parentEntity: NULL,
        hostType: $host->getEntityTypeId(),
        hostId: (string) ($host->id() ?? '0'),
        hostFieldName: $fieldName,
        isNewRevision: $isNewRevision,
        form: $form,
        form_state: $form_state,
      );

      $massaged[$delta] = [
        'target_id' => $rootEntity->id(),
        'target_revision_id' => $rootEntity->getTreeRevisionId(),
        'entity' => $rootEntity,
      ];
    }
    return $massaged;
  }

  /**
   *
   */
  private function extractAndSaveBranch(
    array $nodeState,
    array $submittedValues,
    ?CombiGrpTypeEntityInterface $parentEntity,
    string $hostType,
    string $hostId,
    string $hostFieldName,
    bool $isNewRevision,
    array $form,
    FormStateInterface $form_state,
  ): CombiGrpTypeEntityInterface {
    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface $entity */
    $entity = $nodeState['entity'];
    if ($entity->isNew() || $isNewRevision) {
      $entity->setNewRevision(TRUE);
    }

    $entity->setWeight((int) ($submittedValues['weight'] ?? 0));
    $entity->setHostContext($hostType, $hostId, $hostFieldName);
    $entity->setParentItem($parentEntity);

    $formDisplay = EntityFormDisplay::collectRenderDisplay($entity, 'default');
    $subForm = ['#parents' => []];
    $tempState = clone $form_state;
    $tempState->setValues($submittedValues['fields'] ?? []);
    $formDisplay->extractFormValues($entity, $subForm, $tempState);

    $entity->save();

    foreach ($nodeState['children'] ?? [] as $childKey => $instances) {
      foreach ($instances as $idx => $childState) {
        $childSubmitted = $submittedValues['children'][$childKey][$idx]['item'] ?? [];
        $this->extractAndSaveBranch(
          nodeState: $childState,
          submittedValues: $childSubmitted,
          parentEntity: $entity,
          hostType: $hostType,
          hostId: $hostId,
          hostFieldName: $hostFieldName,
          isNewRevision: $isNewRevision,
          form: $form,
          form_state: $form_state,
        );
      }
    }

    return $entity;
  }

  /**
   *
   */
  private function hydrateTreeState(CombiGrpTypeEntityInterface $entity, CombiGrpTypeInterface $bundle): array {
    $childrenBySubgroup = [];
    if (!$entity->isNew()) {
      foreach ($entity->getChildren() as $child) {
        if ($child instanceof CombiGrpTypeEntityInterface) {
          $childrenBySubgroup[$child->getSubgroup()][] = $this->hydrateTreeState($child, $bundle);
        }
      }
    }
    else {
      // Pre-populate 1 initial instance for each direct child subgroup on new forms
      // so editors see the nested fields immediately without an extra click.
      foreach ($this->getDirectChildDefinitions($bundle, $entity->getSubgroup()) as $childDef) {
        $stub = $this->createStubEntity($bundle->id(), $childDef->machineName, $childDef->level);
        $childrenBySubgroup[$childDef->machineName][] = $this->hydrateTreeState($stub, $bundle);
      }
    }

    return [
      'entity' => $entity,
      'children' => $childrenBySubgroup,
    ];
  }

  /**
   *
   */
  private function createStubEntity(string $bundleId, string $subgroup, int $level): CombiGrpTypeEntityInterface {
    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface $entity */
    $entity = $this->entityTypeManager->getStorage('combi_grp')->create([
      'type' => $bundleId,
      'subgroup' => $subgroup,
      'level' => $level,
      'weight' => 0,
    ]);
    return $entity;
  }

  /**
   * @return \Drupal\combi_grp_type\ValueObject\CombiGrpTypeLevelDefinition[]
   */
  private function getDirectChildDefinitions(CombiGrpTypeInterface $bundle, string $parentSubgroup): array {
    $matches = [];
    foreach ($bundle->getLevels() as $def) {
      if ($def->level === 0 || $def->machineName === '') {
        continue;
      }
      $defParent = $def->parentMachineName !== '' ? $def->parentMachineName : 'root';
      if ($defParent === $parentSubgroup) {
        $matches[] = $def;
      }
    }
    return $matches;
  }

}
