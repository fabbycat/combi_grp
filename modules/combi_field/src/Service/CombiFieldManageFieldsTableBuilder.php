<?php

declare(strict_types=1);

namespace Drupal\combi_field\Service;

use Drupal\combi_field\CombiFieldTypeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Builds the hierarchical Manage Fields table render array for Combi fields.
 */
final class CombiFieldManageFieldsTableBuilder implements CombiFieldManageFieldsTableBuilderInterface {

  use StringTranslationTrait;

  public function __construct(
    protected FieldTypePluginManagerInterface $fieldTypeManager,
    protected ConfigFactoryInterface $configFactory,
    protected CombiFieldDiscoveryInterface $discovery,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildTable(CombiFieldTypeInterface $combiFieldType): array {
    $table = [
      '#type' => 'table',

      '#header' => [
        $this->t('Field'),
        $this->t('Machine name'),
        $this->t('Field type'),
        $this->t('Operations'),
      ],
      '#empty' => $this->t('No fields are present yet. Click "+ Add subfield" above to add one.'),
    ];

    $context = [
      'definitions' => $this->fieldTypeManager->getDefinitions(),
      'max_depth' => (int) ($this->configFactory->get('combi_field.settings')->get('max_depth') ?? 3),
      'ancestor_depth' => $this->discovery->getAncestorDepth((string) $combiFieldType->id()),
    ];

    $this->appendRows($table, $combiFieldType, $combiFieldType->getSubfields(), $context, '', 0);

    return $table;
  }

  /**
   * Recursively appends table rows for subfields and nested inline subgroups.
   */
  protected function appendRows(
    array &$table,
    CombiFieldTypeInterface $combiFieldType,
    array $subfields,
    array $context,
    string $parentPath,
    int $depth,
  ): void {
    uasort($subfields, static fn(array $a, array $b): int => ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0));

    foreach ($subfields as $name => $subfield) {
      $name = (string) ($subfield['name'] ?? $name);
      $dotPath = $parentPath === '' ? $name : $parentPath . '.' . $name;
      $rowKey = str_replace('.', '__', $dotPath);

      $table[$rowKey] = $this->buildSingleRow($combiFieldType, $subfield, $name, $parentPath, $dotPath, $depth, $context);

      if (($subfield['type'] ?? '') === 'combi_group' && !empty($subfield['subfields']) && is_array($subfield['subfields'])) {
        $this->appendRows($table, $combiFieldType, $subfield['subfields'], $context, $dotPath, $depth + 1);
      }
    }
  }

  /**
   * Builds a single table row render array for a subfield or inline subgroup.
   */
  protected function buildSingleRow(
    CombiFieldTypeInterface $combiFieldType,
    array $subfield,
    string $name,
    string $parentPath,
    string $dotPath,
    int $depth,
    array $context,
  ): array {
    $typeId = (string) ($subfield['type'] ?? '');
    $isGroup = $typeId === 'combi_group';
    $maxDepth = $context['max_depth'];
    // Root is level 1, so a group row at $depth is wrapper level ($ancestor_depth + $depth + 2).
    $wrapperLevel = $context['ancestor_depth'] + $depth + 2;
    $canAddField = $isGroup && ($maxDepth === 0 || $wrapperLevel <= $maxDepth);
    $canAddSubgroup = $isGroup && ($maxDepth === 0 || ($wrapperLevel + 1) <= $maxDepth);

    return [
      'label' => $this->buildLabelCell((string) ($subfield['label'] ?? $name), $depth),
      'name' => ['#plain_text' => $name],
      'type' => ['#plain_text' => (string) $this->resolveTypeLabel($typeId, $context['definitions'])],
      'operations' => [
        '#type' => 'operations',
        '#links' => $this->buildRowOperations((string) $combiFieldType->id(), $name, $parentPath, $dotPath, $canAddField, $canAddSubgroup),
      ],
    ];
  }

  /**
   * Builds the label cell, prepending indentation markers for nested rows.
   */
  protected function buildLabelCell(string $label, int $depth): array {
    if ($depth <= 0) {
      return ['#plain_text' => $label];
    }

    return [
      'indentation' => [
        '#theme' => 'indentation',
        '#size' => $depth,
      ],
      'text' => ['#plain_text' => $label],
    ];
  }

  /**
   * Resolves the human-readable field type label for display in the table.
   */
  protected function resolveTypeLabel(string $typeId, array $definitions): string|\Stringable {
    if ($typeId === 'combi_group') {
      return $this->t('Subgroup (combi_group)');
    }
    if (isset($definitions[$typeId])) {
      return $this->t('@label (@id)', [
        '@label' => $definitions[$typeId]['label'],
        '@id' => $typeId,
      ]);
    }
    return $typeId;
  }

  /**
   * Builds the dropbutton operation links for a subfield row.
   */
  protected function buildRowOperations(
    string $combiTypeId,
    string $name,
    string $parentPath,
    string $dotPath,
    bool $canAddField,
    bool $canAddSubgroup,
  ): array {
    $modalAttrs = [
      'class' => ['use-ajax'],
      'data-dialog-type' => 'modal',
      'data-dialog-options' => '{"width":700}',
    ];

    $links = [];
    if ($canAddField) {
      $links['add_child'] = [
        'title' => $this->t('Add field'),
        'url' => Url::fromRoute('combi_field.subfield_add', ['combi_field_type' => $combiTypeId], ['query' => ['parent' => $dotPath]]),
        'attributes' => $modalAttrs,
      ];
    }
    if ($canAddSubgroup) {
      $links['add_subgroup'] = [
        'title' => $this->t('Add subgroup'),
        'url' => Url::fromRoute('combi_field.subgroup_add', ['combi_field_type' => $combiTypeId], ['query' => ['parent' => $dotPath]]),
        'attributes' => $modalAttrs,
      ];
    }

    $query = $parentPath !== '' ? ['query' => ['parent' => $parentPath]] : [];
    $links['edit'] = [
      'title' => $this->t('Edit'),
      'url' => Url::fromRoute('combi_field.subfield_edit', ['combi_field_type' => $combiTypeId, 'subfield' => $name], $query),
      'attributes' => $modalAttrs,
    ];
    $links['delete'] = [
      'title' => $this->t('Delete'),
      'url' => Url::fromRoute('combi_field.subfield_delete', ['combi_field_type' => $combiTypeId, 'subfield' => $name], $query),
    ];

    return $links;
  }

}
