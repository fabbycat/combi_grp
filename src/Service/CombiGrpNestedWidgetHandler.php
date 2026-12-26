<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpNestedWidgetHandlerInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeBuilderInterface;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;

final readonly class CombiGrpNestedWidgetHandler implements CombiGrpNestedWidgetHandlerInterface {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private EntityDisplayRepositoryInterface $displayRepository,
    private CombiGrpTreeBuilderInterface $treeBuilder,
  ) {}

  public function buildActiveFormFields(
    CombiGrpItemInterface $item,
    array $activeFieldNames,
    array $parents,
    array &$form,
    FormStateInterface $formState,
  ): array {
    $formDisplay = $this->displayRepository->getFormDisplay($item->getEntityTypeId(), $item->bundle(), 'default');
    $subform = ['#parents' => $parents];
    $formDisplay->buildForm($item, $subform, $formState);

    $rendered = [];
    foreach (array_keys($formDisplay->getComponents()) as $componentName) {
      if (in_array((string) $componentName, $activeFieldNames, TRUE) && isset($subform[$componentName])) {
        $rendered[$componentName] = $subform[$componentName];
      }
    }

    unset($form['#id']);
    return $rendered;
  }

  public function saveBranchEntity(
    CombiGrpItemInterface $item,
    array $activeFieldNames,
    array $submittedValues,
    array &$form,
    FormStateInterface $formState,
  ): void {
    $formDisplay = $this->displayRepository->getFormDisplay($item->getEntityTypeId(), $item->bundle(), 'default');
    $subform = ['#parents' => []];
    $formDisplay->buildForm($item, $subform, $formState);

    foreach (array_keys($formDisplay->getComponents()) as $componentName) {
      if (!in_array((string) $componentName, $activeFieldNames, TRUE) && isset($subform[$componentName])) {
        unset($subform[$componentName]);
      }
    }

    $subformState = clone $formState;
    $subformState->setValues($submittedValues);
    $formDisplay->extractFormValues($item, $subform, $subformState);
    $item->save();
    unset($form['#id']);
  }

  public function hydrateTreeState(CombiGrpItemInterface $root, array $levels): array {
    $childrenBySubgroup = [];
    $existingChildren = $root->getChildren();

    if ($existingChildren !== []) {
      foreach ($existingChildren as $child) {
        $childrenBySubgroup[$child->getSubgroup()][] = $this->hydrateTreeState($child, $levels);
      }
      return ['entity' => $root, 'children' => $childrenBySubgroup];
    }

    foreach ($this->treeBuilder->getDirectChildDefinitions($levels, $root->getSubgroup()) as $childDef) {
      $stub = $this->createStubEntity($root->getEntityTypeId(), $root->bundle(), $childDef->machineName, $childDef->level);
      $childrenBySubgroup[$childDef->machineName][] = $this->hydrateTreeState($stub, $levels);
    }

    return ['entity' => $root, 'children' => $childrenBySubgroup];
  }

  public function appendStubNode(
    FormStateInterface $formState,
    string $stateKey,
    array $addPath,
    string $entityTypeId,
    string $bundleId,
    string $subgroupName,
    int $level,
  ): void {
    $treeState = (array) $formState->get($stateKey);
    $existing = (array) (NestedArray::getValue($treeState, $addPath) ?? []);
    $existing[] = [
      'entity' => $this->createStubEntity($entityTypeId, $bundleId, $subgroupName, $level),
      'children' => [],
    ];
    NestedArray::setValue($treeState, $addPath, $existing);
    $formState->set($stateKey, $treeState);
    $formState->setRebuild();
  }

  public function removeNodeAtPath(FormStateInterface $formState, string $stateKey, array $nodePath): void {
    $treeState = (array) $formState->get($stateKey);
    $index = array_pop($nodePath);
    $siblings = (array) (NestedArray::getValue($treeState, $nodePath) ?? []);

    if ($index !== NULL && isset($siblings[$index]['entity']) && !$siblings[$index]['entity']->isNew()) {
      $treeState['deleted'][] = $siblings[$index]['entity'];
    }

    unset($siblings[$index]);
    NestedArray::setValue($treeState, $nodePath, array_values($siblings));
    $formState->set($stateKey, $treeState);
    $formState->setRebuild();
  }

  private function createStubEntity(string $entityTypeId, string $bundleId, string $subgroupName, int $level): CombiGrpItemInterface {
    /** @var \Drupal\combi_grp\Contract\CombiGrpItemInterface $stub */
    $stub = $this->entityTypeManager->getStorage($entityTypeId)->create([
      'type' => $bundleId,
      'subgroup' => $subgroupName,
      'level' => $level,
    ]);
    return $stub;
  }

}

