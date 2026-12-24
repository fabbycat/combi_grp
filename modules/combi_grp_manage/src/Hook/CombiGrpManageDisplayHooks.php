<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Hook;

use Drupal\combi_grp\Contract\CombiGrpHierarchyTableHelperInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeBuilderInterface;
use Drupal\combi_grp\ValueObject\CombiGrpLevelDefinition;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\Core\Entity\Display\EntityDisplayInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 *
 */
final readonly class CombiGrpManageDisplayHooks {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CombiGrpTypeLevelResolverInterface $levelResolver,
    private CombiGrpTreeBuilderInterface $treeBuilder,
    private CombiGrpHierarchyTableHelperInterface $tableHelper,
    private RouteMatchInterface $routeMatch,
  ) {}

  /**
 *
 */
  #[Hook('form_entity_view_display_edit_form_alter')]
  public function alterDisplayOverviewForm(array &$form, FormStateInterface $formState): void {
    $bundle = $this->resolveCurrentBundle();
    if ($bundle === NULL || !isset($form['fields']) || !is_array($form['fields'])) {
      return;
    }

    $fieldsTable = &$form['fields'];
    $fieldKeys = array_filter(array_keys($fieldsTable), static fn(string|int $key): bool => is_string($key) && !str_starts_with($key, '#'));

    $placed = [];
    $ordered = [];

    $this->collectSubgroupRows($bundle->id(), 'root', 0, $fieldsTable, $fieldKeys, $placed, $ordered);

    foreach ($this->treeBuilder->flattenDefinitionsDepthFirst($bundle->getLevels()) as $subgroup) {
      $ordered['subgroup__' . $subgroup->machineName] = $this->buildDisplaySubgroupRow($subgroup);
      $this->collectSubgroupRows($bundle->id(), $subgroup->machineName, $subgroup->level, $fieldsTable, $fieldKeys, $placed, $ordered);
    }

    foreach ($fieldKeys as $key) {
      if (!isset($placed[$key])) {
        $ordered[$key] = $fieldsTable[$key];
      }
    }

    $properties = array_filter($fieldsTable, static fn(string|int $key): bool => is_string($key) && str_starts_with($key, '#'), ARRAY_FILTER_USE_KEY);

    $fieldsTable = $properties + $ordered;
    array_unshift($form['actions']['submit']['#submit'], [$this, 'extractSubgroupsFromDisplayForm']);
    $formState->set('combi_grp_bundle_id', $bundle->id());
  }

  /**
   *
   */
  public function extractSubgroupsFromDisplayForm(array &$form, FormStateInterface $formState): void {
    $formObject = $formState->getFormObject();
    $display = $formObject instanceof EntityFormInterface ? $formObject->getEntity() : NULL;
    if (!$display instanceof EntityDisplayInterface || $display->getTargetEntityTypeId() !== 'combi_grp') {
      return;
    }

    $bundleId = $display->getTargetBundle();
    foreach ($form['fields'] ?? [] as $fieldName => $row) {
      if (!is_string($fieldName) || !str_starts_with($fieldName, 'field_') || !is_array($row)) {
        continue;
      }
      $parent = (string) ($row['parent_wrapper']['parent'] ?? '');
      if (str_starts_with($parent, 'subgroup__')) {
        $this->levelResolver->assignFieldToSubgroup($bundleId, $fieldName, substr($parent, strlen('subgroup__')));
      }
    }
  }

  /**
   *
   */
  private function resolveCurrentBundle(): ?CombiGrpTypeInterface {
    $param = $this->routeMatch->getParameter('combi_grp_type');
    if ($param instanceof CombiGrpTypeInterface) {
      return $param;
    }
    if (is_string($param) && $param !== '') {
      $loaded = $this->entityTypeManager->getStorage('combi_grp_type')->load($param);
      return $loaded instanceof CombiGrpTypeInterface ? $loaded : NULL;
    }
    return NULL;
  }

  /**
   *
   */
  private function collectSubgroupRows(
    string $bundleId,
    string $subgroupName,
    int $indentLevel,
    array $fieldsTable,
    array $fieldKeys,
    array &$placed,
    array &$ordered,
  ): void {
    foreach ($this->levelResolver->getFieldNamesForSubgroup($bundleId, $subgroupName) as $fieldName) {
      if (!in_array($fieldName, $fieldKeys, TRUE)) {
        continue;
      }
      $placed[$fieldName] = TRUE;
      $row = $fieldsTable[$fieldName];
      $ordered[$fieldName] = $indentLevel > 0 ? $this->decorateDisplayFieldRow($row, $indentLevel) : $row;
    }
  }

  /**
   *
   */
  private function buildDisplaySubgroupRow(CombiGrpLevelDefinition $subgroup): array {
    return [
      '#attributes' => ['class' => ['combi-grp-subgroup-row', 'combi-grp-level-' . $subgroup->level]],
      'human_name' => [
        '#wrapper_attributes' => ['style' => $this->tableHelper->buildPaddingStyle($subgroup->level - 1)],
        '#markup' => new TranslatableMarkup('@prefix<strong>@label</strong> <span class="description">(<code>@machine</code> · Level @level)</span>', [
          '@prefix' => $this->tableHelper->buildSubgroupPrefix($subgroup),
          '@label' => $subgroup->label,
          '@machine' => $subgroup->machineName,
          '@level' => $subgroup->level,
        ]),
      ],
      'weight' => ['#markup' => ''],
      'parent_wrapper' => [
        'parent' => ['#type' => 'hidden', '#value' => ''],
        'hidden_name' => ['#type' => 'hidden', '#value' => 'subgroup__' . $subgroup->machineName],
      ],
      'region' => ['#markup' => ''],
      'plugin' => ['#markup' => new TranslatableMarkup('Subgroup wrapper')],
      'settings_summary' => ['#markup' => ''],
      'settings_edit' => ['#markup' => ''],
    ];
  }

  /**
   *
   */
  private function decorateDisplayFieldRow(array $row, int $indentLevel): array {
    $row['#attributes']['class'][] = 'combi-grp-nested-field';
    if (isset($row['human_name']['#markup'])) {
      $row['human_name']['#wrapper_attributes']['style'] = $this->tableHelper->buildPaddingStyle($indentLevel);
      $row['human_name']['#markup'] = '— ' . $row['human_name']['#markup'];
    }
    return $row;
  }

}
