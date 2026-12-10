<?php

declare(strict_types=1);

namespace Drupal\combi_field\Form;

use Drupal\combi_field\CombiFieldManagerInterface;
use Drupal\combi_field\CombiFieldTypeInterface;
use Drupal\combi_grp\CombiGrpFieldWizardBuilderInterface;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists and manages subfields attached to a CombiFieldType entity.
 */
final class CombiFieldManageFieldsForm extends FormBase {

  public function __construct(
    protected FieldTypePluginManagerInterface $fieldTypeManager,
    protected CombiGrpFieldWizardBuilderInterface $wizardBuilder,
    protected CombiFieldManagerInterface $combiFieldManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('plugin.manager.field.field_type'),
      $container->get('combi_grp.wizard_builder'),
      $container->get('combi_field.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'combi_field_manage_fields_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?CombiFieldTypeInterface $combi_field_type = NULL): array {
    if (!$combi_field_type) {
      return $form;
    }

    $form['#attached']['library'][] = 'core/drupal.dialog.ajax';
    $form['#attached']['library'][] = 'field_ui/drupal.field_ui';
    $form['#attached']['library'][] = 'field_ui/drupal.field_ui.manage_fields';
    $this->wizardBuilder->attachCategoryLibraries($form);

    $definitions = $this->fieldTypeManager->getDefinitions();
    $maxDepth = (int) ($this->config('combi_field.settings')->get('max_depth') ?? 3);
    $ancestorDepth = $this->combiFieldManager->getAncestorDepth((string) $combi_field_type->id());

    $form['fields'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Field'),
        $this->t('Machine name'),
        $this->t('Field type'),
        $this->t('Operations'),
      ],
      '#empty' => $this->t('No fields are present yet. Click "+ Add subfield" above to add one.'),
    ];

    $this->buildFieldRows(
      $form['fields'],
      $combi_field_type,
      $combi_field_type->getSubfields(),
      $definitions,
      '',
      0,
      $ancestorDepth,
      $maxDepth
    );

    return $form;
  }

  /**
   * Recursively populates table rows for fields and inline subgroups.
   */
  protected function buildFieldRows(
    array &$table,
    CombiFieldTypeInterface $combiFieldType,
    array $subfields,
    array $definitions,
    string $parentPath,
    int $depth,
    int $ancestorDepth,
    int $maxDepth,
  ): void {
    uasort($subfields, static fn(array $a, array $b): int => ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0));

    foreach ($subfields as $name => $subfield) {
      $name = (string) ($subfield['name'] ?? $name);
      $dotPath = $parentPath === '' ? $name : $parentPath . '.' . $name;
      $rowKey = str_replace('.', '__', $dotPath);
      $typeId = (string) ($subfield['type'] ?? '');
      $isGroup = $typeId === 'combi_group';
      $currentTotalDepth = $depth + 1 + $ancestorDepth;

      if ($isGroup) {
        $typeLabel = $this->t('Subgroup (combi_group)');
      }
      elseif (isset($definitions[$typeId])) {
        $typeLabel = $this->t('@label (@id)', ['@label' => $definitions[$typeId]['label'], '@id' => $typeId]);
      }
      else {
        $typeLabel = $typeId;
      }

      if ($depth > 0) {
        $table[$rowKey]['label'] = [
          'indentation' => [
            '#theme' => 'indentation',
            '#size' => $depth,
          ],
          'text' => ['#plain_text' => (string) ($subfield['label'] ?? $name)],
        ];
      }
      else {
        $table[$rowKey]['label'] = ['#plain_text' => (string) ($subfield['label'] ?? $name)];
      }

      $table[$rowKey]['name'] = ['#plain_text' => $name];
      $table[$rowKey]['type'] = ['#plain_text' => (string) $typeLabel];

      $links = [];
      if ($isGroup && $currentTotalDepth < $maxDepth) {
        $links['add_child'] = [
          'title' => $this->t('Add field'),
          'url' => Url::fromRoute('combi_field.subfield_add', [
            'combi_field_type' => $combiFieldType->id(),
          ], [
            'query' => ['parent' => $dotPath],
          ]),
          'attributes' => [
            'class' => ['use-ajax'],
            'data-dialog-type' => 'modal',
            'data-dialog-options' => '{"width":700}',
          ],
        ];
      }

      $links['edit'] = [
        'title' => $this->t('Edit'),
        'url' => Url::fromRoute('combi_field.subfield_edit', [
          'combi_field_type' => $combiFieldType->id(),
          'subfield' => $name,
        ], $parentPath !== '' ? ['query' => ['parent' => $parentPath]] : []),
        'attributes' => [
          'class' => ['use-ajax'],
          'data-dialog-type' => 'modal',
          'data-dialog-options' => '{"width":700}',
        ],
      ];

      $links['delete'] = [
        'title' => $this->t('Delete'),
        'url' => Url::fromRoute('combi_field.subfield_delete', [
          'combi_field_type' => $combiFieldType->id(),
          'subfield' => $name,
        ], $parentPath !== '' ? ['query' => ['parent' => $parentPath]] : []),
      ];

      $table[$rowKey]['operations'] = [
        '#type' => 'operations',
        '#links' => $links,
      ];

      if ($isGroup && !empty($subfield['subfields']) && is_array($subfield['subfields'])) {
        $this->buildFieldRows(
          $table,
          $combiFieldType,
          $subfield['subfields'],
          $definitions,
          $dotPath,
          $depth + 1,
          $ancestorDepth,
          $maxDepth
        );
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {}

}
