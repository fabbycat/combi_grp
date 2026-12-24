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

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    CombiGrpSettingsInterface $combiGrpSettings,
    private readonly FieldTypePluginManagerInterface $fieldTypeManager,
    private readonly FieldTypeCategoryManagerInterface $categoryManager,
  ) {
    parent::__construct($config_factory, $typedConfigManager, $combiGrpSettings);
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
      $form['categories'][$categoryId] = $this->buildCategoryGroup($categoryId, $groupData['label'], $groupData['options']);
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
        'allow_all' => !empty($values['allow_all']),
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
  private function buildCategoryGroup(string $categoryId, string $label, array $options): array {
    $policy = $this->combiGrpSettings->getFieldCategoryPolicy($categoryId);
    $isOpen = $policy['allow_all'] || $policy['field_types'] !== [];
    $group = $this->buildDetailsGroup(new TranslatableMarkup('@label', ['@label' => $label]), $isOpen);

    $group['allow_all'] = [
      '#type' => 'checkbox',
      '#title' => new TranslatableMarkup('Allow all field types'),
      '#description' => new TranslatableMarkup('Automatically allow field types provided by newly installed modules.'),
      '#default_value' => $policy['allow_all'],
    ];

    $group['field_types'] = [
      '#type' => 'checkboxes',
      '#title' => new TranslatableMarkup('Allowed @label field types', ['@label' => strtolower($label)]),
      '#options' => $options,
      '#default_value' => array_values(array_intersect($policy['field_types'], array_keys($options))),
    ];

    return $group;
  }

}
