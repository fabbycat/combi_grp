<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\combi_grp\Form\CombiGrpSettingsFormBase;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Field\FieldTypeCategoryManagerInterface;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
final class CombiGrpManageAllowedFieldsForm extends CombiGrpSettingsFormBase {

  protected FieldTypePluginManagerInterface $fieldTypeManager;

  protected FieldTypeCategoryManagerInterface $categoryManager;

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    CombiGrpSettingsInterface $combiGrpSettings,
    FieldTypePluginManagerInterface $fieldTypeManager,
    FieldTypeCategoryManagerInterface $categoryManager,
  ) {
    parent::__construct($config_factory, $typedConfigManager, $combiGrpSettings);
    $this->fieldTypeManager = $fieldTypeManager;
    $this->categoryManager = $categoryManager;
  }

  /**
   *
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get(CombiGrpSettingsInterface::class),
      $container->get('plugin.manager.field.field_type'),
      $container->get('plugin.manager.field.field_type_category'),
    );
  }

  /**
   *
   */
  public function getFormId(): string {
    return 'combi_grp_manage_allowed_fields_form';
  }

  /**
   *
   */
  protected function getPrimaryConfigName(): string {
    return CombiGrpSettingsInterface::CONFIG_NAME;
  }

  /**
   *
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['help'] = [
      '#markup' => '<p>' . new TranslatableMarkup('Configure which field types may be added inside Combi Group bundles and subgroups. Leave all field types unchecked in a group to allow all of its field types by default.') . '</p>',
    ];

    $form['categories'] = [
      '#type' => 'container',
      '#tree' => TRUE,
    ];

    foreach ($this->getGroupedFieldTypes() as $categoryId => $groupData) {
      $form['categories'][$categoryId] = $this->buildCategoryGroup($categoryId, $groupData['label'], $groupData['options'], $form_state);
    }

    return parent::buildForm($form, $form_state);
  }

  /**
   *
   */
  protected function saveConfiguration(array $form, FormStateInterface $form_state): void {
    if (!isset($form['#form_id'])) {
      return;
    }

    $policies = [];
    foreach ((array) $form_state->getValue('categories') as $categoryId => $values) {
      $catId = (string) $categoryId;
      $fieldTypes = array_values(array_map('strval', array_filter((array) ($values['field_types'] ?? []))));

      $policies[$catId] = [
        'allow_on_install' => !empty($values['allow_on_install']),
        'field_types' => $fieldTypes,
      ];
    }

    $this->config($this->getPrimaryConfigName())
      ->set('field_type_policies', $policies)
      ->save();
  }

  /**
   * @return array<string, array{label: string, options: array<string, string>}>
   */
  private function getGroupedFieldTypes(): array {
    $categories = $this->categoryManager->getDefinitions();
    $grouped = [];

    foreach ($this->fieldTypeManager->getUiDefinitions() as $fieldTypeId => $definition) {
      if (str_starts_with((string) $fieldTypeId, 'combi_grp_ref')) {
        continue;
      }

      $rawCategory = (string) ($definition['category'] ?? '');
      $categoryId = ($rawCategory !== '' && isset($categories[$rawCategory])) ? $rawCategory : 'other';
      $categoryLabel = $categoryId !== 'other'
        ? (string) $categories[$categoryId]['label']
        : (string) new TranslatableMarkup('Other');

      $grouped[$categoryId]['label'] = $categoryLabel;
      $grouped[$categoryId]['options'][(string) $fieldTypeId] = (string) ($definition['label'] ?? $fieldTypeId);
    }

    uasort($grouped, static fn(array $left, array $right): int => $left['label'] <=> $right['label']);
    foreach ($grouped as &$item) {
      asort($item['options']);
    }

    return $grouped;
  }

  /**
   *
   */
  private function buildCategoryGroup(string $categoryId, string $label, array $options, FormStateInterface $formState): array {
    $policy = $this->combiGrpSettings->getFieldCategoryPolicy($categoryId);
    $wrapperId = 'combi-grp-category-' . strtr($categoryId, '_', '-');
    $groupParents = ['categories', $categoryId];
    $checkboxParents = ['categories', $categoryId, 'field_types'];
    $selected = $this->resolveBulkCheckboxSelection($formState, $checkboxParents, $options, $policy['field_types']);

    $isOpen = $policy['allow_on_install'] || $selected !== [];
    $group = $this->buildDetailsGroup(new TranslatableMarkup('@label', ['@label' => $label]), [
      '#open' => $isOpen,
      '#tree' => TRUE,
    ]);

    $group['#prefix'] = '<div id="' . $wrapperId . '">';
    $group['#suffix'] = '</div>';

    $group['allow_on_install'] = [
      '#type' => 'checkbox',
      '#title' => new TranslatableMarkup('Allow fields on install'),
      '#description' => new TranslatableMarkup('Automatically allow any field types provided by newly installed modules.'),
      '#default_value' => $policy['allow_on_install'],
    ];

    $group['field_types'] = [
      '#type' => 'checkboxes',
      '#title' => new TranslatableMarkup('Allowed @label field types', ['@label' => strtolower($label)]),
      '#options' => $options,
      '#default_value' => $selected,
    ];

    $optionKeys = array_map('strval', array_keys($options));
    $group['bulk_actions'] = $this->buildBulkCheckboxActions($categoryId, $groupParents, $checkboxParents, $optionKeys, $wrapperId);
    return $group;
  }

}
