<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

use Drupal\Core\Form\FormStateInterface;

/**
 *
 */
interface CombiGrpNestedWidgetHandlerInterface {

  /**
   * Builds inline form elements for active fields on a CombiGrpItemInterface using its form display.
   *
   * @param string[] $activeFieldNames
   * @param string[] $parents
   *
   * @return array<string, mixed>
   */
  public function buildActiveFormFields(
    CombiGrpItemInterface $item,
    array $activeFieldNames,
    array $parents,
    array &$form,
    FormStateInterface $formState,
  ): array;

  /**
   * Extracts submitted form values for active fields onto the entity and saves it.
   *
   * @param string[] $activeFieldNames
   */
  public function saveBranchEntity(
    CombiGrpItemInterface $item,
    array $activeFieldNames,
    array $submittedValues,
    array &$form,
    FormStateInterface $formState,
  ): void;

  /**
   * Hydrates a recursive tree-state array from an existing root item and level definitions.
   *
   * @param array<string, \Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition> $levels
   *
   * @return array{entity: \Drupal\combi_grp\Contract\CombiGrpItemInterface, children: array<string, mixed>}
   */
  public function hydrateTreeState(CombiGrpItemInterface $root, array $levels): array;

  /**
   * Appends a new child stub node into form state at the specified tree path.
   *
   * @param array<int|string> $addPath
   */
  public function appendStubNode(
    FormStateInterface $formState,
    string $stateKey,
    array $addPath,
    string $entityTypeId,
    string $bundleId,
    string $subgroupName,
    int $level,
  ): void;

  /**
   * Removes a node from form state at the specified tree path and queues existing entities for deletion.
   *
   * @param array<int|string> $nodePath
   */
  public function removeNodeAtPath(FormStateInterface $formState, string $stateKey, array $nodePath): void;

}
