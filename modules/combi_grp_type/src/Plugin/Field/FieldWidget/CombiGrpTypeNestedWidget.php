<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Plugin\Field\FieldWidget;

use Drupal\combi_grp\Plugin\Field\FieldWidget\CombiGrpWidgetBase;
use Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition;
use Drupal\combi_grp\ValueObject\CombiGrpWidgetServices;
use Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\combi_grp\Plugin\Field\FieldType\CombiGrpRefItem;

/**
 *
 */
#[FieldWidget(
  id: 'combi_grp_nested_widget',
  label: new TranslatableMarkup('Combi Group nested form'),
  field_types: ['combi_grp_ref'],
)]
final class CombiGrpTypeNestedWidget extends CombiGrpWidgetBase {

  protected CombiGrpTypeLevelResolverInterface $levelResolver;

  public function __construct(
    $plugin_id,
    $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    array $third_party_settings,
    CombiGrpWidgetServices $combiServices,
    CombiGrpTypeLevelResolverInterface $levelResolver,
  ) {
    parent::__construct($plugin_id, $plugin_definition, $field_definition, $settings, $third_party_settings, $combiServices);
    $this->levelResolver = $levelResolver;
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
      $container->get(CombiGrpWidgetServices::class),
      $container->get(CombiGrpTypeLevelResolverInterface::class),
    );
  }

  /**
   *
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $bundleId = $this->resolveTargetBundleId();
    $bundle = $this->combiServices->entityTypeManager->getStorage('combi_grp_type')->load($bundleId);
    if (!$bundle instanceof CombiGrpTypeInterface) {
      return $element;
    }

    $wrapperId = 'combi-grp-widget-' . $this->fieldDefinition->getName() . '-' . $delta;
    $stateKey = $this->getTreeStateKey((int) $delta);
    $treeState = $this->initializeTreeState($items, (int) $delta, $bundle, $stateKey, $form_state);

    $element['#prefix'] = '<div id="' . $wrapperId . '">';
    $element['#suffix'] = '</div>';
    $element['tree'] = $this->buildItemForm($treeState['root'], $bundle, ['root'], $stateKey, $wrapperId, $form, $form_state);
    $element['state_key'] = ['#type' => 'value', '#value' => $stateKey];

    return $element;
  }

  /**
   *
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    $formObject = $form_state->getFormObject();
    if (!$formObject instanceof EntityFormInterface) {
      return [];
    }

    $host = $formObject->getEntity();
    $hostContext = [$host->getEntityTypeId(), (string) ($host->id() ?? '0'), $this->fieldDefinition->getName()];
    $result = [];

    foreach ($values as $delta => $deltaValues) {
      $stateKey = $deltaValues['state_key'] ?? $this->getTreeStateKey((int) $delta);
      $treeState = $form_state->get($stateKey);
      if (!is_array($treeState) || !isset($treeState['root'])) {
        continue;
      }

      $this->deleteRemovedEntities($treeState['deleted'] ?? []);
      $rootEntity = $this->extractAndSaveBranch($treeState['root'], $deltaValues['tree'] ?? [], NULL, $hostContext, $form, $form_state);
      $result[$delta] = [
        'target_id' => $rootEntity->id(),
        'target_revision_id' => $rootEntity->getTreeRevisionId(),
        'entity' => $rootEntity,
      ];
    }

    return $result;
  }

  /**
   *
   */
  public static function addSubgroupSubmit(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    if ($form === [] || !isset($trigger['#combi_state_key'], $trigger['#combi_add_path'])) {
      return;
    }

    /** @var \Drupal\combi_grp\Contract\CombiGrpNestedWidgetHandlerInterface $handler */
    $handler = $trigger['#combi_handler'];
    $handler->appendStubNode(
      $form_state,
      (string) $trigger['#combi_state_key'],
      (array) $trigger['#combi_add_path'],
      'combi_grp',
      (string) $trigger['#combi_bundle'],
      (string) $trigger['#combi_subgroup'],
      (int) $trigger['#combi_level'],
    );
  }

  /**
   *
   */
  public static function removeSubgroupSubmit(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    if ($form === [] || !isset($trigger['#combi_state_key'], $trigger['#combi_node_path'])) {
      return;
    }

    /** @var \Drupal\combi_grp\Contract\CombiGrpNestedWidgetHandlerInterface $handler */
    $handler = $trigger['#combi_handler'];
    $handler->removeNodeAtPath($form_state, (string) $trigger['#combi_state_key'], (array) $trigger['#combi_node_path']);
  }

  /**
   *
   */
  private function initializeTreeState(
    FieldItemListInterface $items,
    int $delta,
    CombiGrpTypeInterface $bundle,
    string $stateKey,
    FormStateInterface $formState,
  ): array {
    $existing = $formState->get($stateKey);
    if (is_array($existing) && isset($existing['root'])) {
      return $existing;
    }

    $fieldItem = $items->get($delta);
    $rootEntity = $fieldItem instanceof CombiGrpRefItem ? $fieldItem->entity : NULL;
    if (!$rootEntity instanceof CombiGrpTypeEntityInterface) {

      /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface $rootEntity */
      $rootEntity = $this->combiServices->entityTypeManager->getStorage('combi_grp')->create([
        'type' => $bundle->id(),
        'subgroup' => 'root',
        'level' => 0,
      ]);
    }

    $treeState = [
      'root' => $this->combiServices->widgetHandler->hydrateTreeState($rootEntity, $bundle->getLevels()),
      'deleted' => [],
    ];
    $formState->set($stateKey, $treeState);
    return $treeState;
  }

  /**
   *
   */
  private function buildItemForm(
    array $nodeState,
    CombiGrpTypeInterface $bundle,
    array $nodePath,
    string $stateKey,
    string $wrapperId,
    array &$form,
    FormStateInterface $formState,
  ): array {
    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface $entity */
    $entity = $nodeState['entity'];
    $subgroupName = $entity->getSubgroup();
    $levels = $bundle->getLevels();
    $groupLabel = isset($levels[$subgroupName]) ? $levels[$subgroupName]->label : $bundle->label();

    $element = [
      '#type' => 'details',
      '#title' => $groupLabel,
      '#open' => TRUE,
      '#attributes' => ['class' => ['combi-grp-widget-branch', 'combi-grp-level-' . $entity->getLevel()]],
    ];

    if ($entity->getLevel() === 0) {
      $element['icon'] = $this->combiServices->iconManager->buildIconRenderArray($bundle->getIconMediaId(), (string) $groupLabel, 24);
    }

    $activeFields = $this->levelResolver->getFieldNamesForSubgroup($bundle->id(), $subgroupName);
    $element['fields'] = $this->combiServices->widgetHandler->buildActiveFormFields($entity, $activeFields, [...$nodePath, 'fields'], $form, $formState);
    $element['children'] = $this->buildChildSections($nodeState, $bundle, $nodePath, $stateKey, $wrapperId, $form, $formState);

    if ($entity->getLevel() > 0) {
      $element['remove_item'] = $this->buildRemoveButton($nodePath, $stateKey, $wrapperId);
    }

    return $element;
  }

  /**
   *
   */
  private function buildChildSections(
    array $nodeState,
    CombiGrpTypeInterface $bundle,
    array $nodePath,
    string $stateKey,
    string $wrapperId,
    array &$form,
    FormStateInterface $formState,
  ): array {
    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface $entity */
    $entity = $nodeState['entity'];
    $sections = ['#type' => 'container'];

    foreach ($this->combiServices->treeBuilder->getDirectChildDefinitions($bundle->getLevels(), $entity->getSubgroup()) as $childDef) {
      $childNodes = $nodeState['children'][$childDef->machineName] ?? [];
      $sections[$childDef->machineName] = ['#type' => 'container'];

      foreach ($childNodes as $index => $childNode) {
        $childPath = [...$nodePath, 'children', $childDef->machineName, $index];
        $sections[$childDef->machineName][$index] = $this->buildItemForm($childNode, $bundle, $childPath, $stateKey, $wrapperId, $form, $formState);
      }

      if ($childDef->cardinality === -1 || count($childNodes) < $childDef->cardinality) {
        $sections[$childDef->machineName]['add_more'] = $this->buildAddMoreButton($childDef, $bundle->id(), $nodePath, $stateKey, $wrapperId);
      }
    }

    return $sections;
  }

  /**
   *
   */
  private function buildAddMoreButton(CombiGrpLevelDefinition $childDef, string $bundleId, array $nodePath, string $stateKey, string $wrapperId): array {
    return [
      '#type' => 'submit',
      '#value' => new TranslatableMarkup('Add @label', ['@label' => $childDef->label]),
      '#name' => 'add_' . implode('_', $nodePath) . '_' . $childDef->machineName,
      '#submit' => [[static::class, 'addSubgroupSubmit']],
      '#limit_validation_errors' => [],
      '#combi_handler' => $this->combiServices->widgetHandler,
      '#combi_state_key' => $stateKey,
      '#combi_add_path' => [...$nodePath, 'children', $childDef->machineName],
      '#combi_bundle' => $bundleId,
      '#combi_subgroup' => $childDef->machineName,
      '#combi_level' => $childDef->level,
      '#ajax' => ['callback' => [static::class, 'ajaxRefreshTree'], 'wrapper' => $wrapperId],
    ];
  }

  /**
   *
   */
  private function buildRemoveButton(array $nodePath, string $stateKey, string $wrapperId): array {
    return [
      '#type' => 'submit',
      '#value' => new TranslatableMarkup('Remove'),
      '#name' => 'remove_' . implode('_', $nodePath),
      '#submit' => [[static::class, 'removeSubgroupSubmit']],
      '#limit_validation_errors' => [],
      '#combi_handler' => $this->combiServices->widgetHandler,
      '#combi_state_key' => $stateKey,
      '#combi_node_path' => $nodePath,
      '#ajax' => ['callback' => [static::class, 'ajaxRefreshTree'], 'wrapper' => $wrapperId],
    ];
  }

  /**
   *
   */
  private function extractAndSaveBranch(
    array $nodeState,
    array $submittedValues,
    ?CombiGrpTypeEntityInterface $parentEntity,
    array $hostContext,
    array &$form,
    FormStateInterface $formState,
  ): CombiGrpTypeEntityInterface {
    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface $entity */
    $entity = $nodeState['entity'];
    $entity->setHostContext($hostContext[0], $hostContext[1], $hostContext[2]);
    $entity->setParentItem($parentEntity);
    $activeFields = $this->levelResolver->getFieldNamesForSubgroup($entity->bundle(), $entity->getSubgroup());
    $this->combiServices->widgetHandler->saveBranchEntity($entity, $activeFields, (array) ($submittedValues['fields'] ?? []), $form, $formState);
    foreach ($nodeState['children'] ?? [] as $subName => $childNodes) {
      foreach ($childNodes as $index => $childNode) {
        $childSubmitted = $submittedValues['children'][$subName][$index] ?? [];
        $this->extractAndSaveBranch($childNode, $childSubmitted, $entity, $hostContext, $form, $formState);
      }
    }
    return $entity;
  }

  /**
   *
   */
  private function deleteRemovedEntities(array $deleted): void {
    if ($deleted !== []) {
      $this->combiServices->entityTypeManager->getStorage('combi_grp')->delete($deleted);
    }
  }

}
