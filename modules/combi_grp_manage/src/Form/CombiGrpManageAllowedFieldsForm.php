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
      '#markup' => '<p>' . new TranslatableMarkup('Configure which field types may be added inside Combi Group bundles and subgroups.') . '</p>',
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

    $grouped = $this->getGroupedFieldTypes();
    $policies = [];

    foreach ((array) $form_state->getValue('categories') as $categoryId => $values) {
      $allowAll = !empty($values['allow_all']);
      $fieldTypes = $allowAll
        ? array_map('strval', array_keys($grouped[$categoryId]['options'] ?? []))
        : array_values(array_map('strval', array_filter((array) ($values['field_types'] ?? []))));

      $policies[(string) $categoryId] = [
        'allow_all' => $allowAll,
        'allow_on_install' => !empty($values['allow_on_install']),
        'allow_on_create' => !empty($values['allow_on_create']),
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

      $categoryId = (string) ($definition['category'] ?? 'general');
      $categoryLabel = isset($categories[$categoryId]['label'])
        ? (string) $categories[$categoryId]['label']
        : ucfirst($categoryId);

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
    $isOpen = $policy['allow_all'] || $policy['allow_on_install'] || $policy['allow_on_create'] || $policy['field_types'] !== [];
    $group = $this->buildDetailsGroup(new TranslatableMarkup('@label', ['@label' => $label]), $isOpen);
    $group += $this->buildPolicyElements($categoryId, $policy);

    $group['field_types'] = [
      '#type' => 'checkboxes',
      '#title' => new TranslatableMarkup('Allowed @label field types', ['@label' => strtolower($label)]),
      '#options' => $options,
      '#default_value' => $policy['allow_all'] ? array_keys($options) : $policy['field_types'],
      '#states' => [
        'disabled' => [':input[name="categories[' . $categoryId . '][allow_all]"]' => ['checked' => TRUE]],
      ],
    ];

    return $group;
  }

  /**
   *
   */
  private function buildPolicyElements(string $categoryId, array $policy): array {
    $allowAllSelector = ':input[name="categories[' . $categoryId . '][allow_all]"]';
    $installSelector = ':input[name="categories[' . $categoryId . '][allow_on_install]"]';

    return [
      'allow_all' => [
        '#type' => 'checkbox',
        '#title' => new TranslatableMarkup('Allow all field types'),
        '#description' => new TranslatableMarkup('Automatically allow all existing field types plus any added on module install or creation.'),
        '#default_value' => $policy['allow_all'],
      ],
      'allow_on_install' => [
        '#type' => 'checkbox',
        '#title' => new TranslatableMarkup('Allow field types on install'),
        '#description' => new TranslatableMarkup('Automatically allow field types provided by newly installed modules, as well as newly created field types.'),
        '#default_value' => $policy['allow_on_install'],
        '#states' => ['disabled' => [$allowAllSelector => ['checked' => TRUE]]],
      ],
      'allow_on_create' => [
        '#type' => 'checkbox',
        '#title' => new TranslatableMarkup('Allow field types on creation'),
        '#description' => new TranslatableMarkup('Automatically allow newly registered field types.'),
        '#default_value' => $policy['allow_on_create'],
        '#states' => [
          'disabled' => [
            [$allowAllSelector => ['checked' => TRUE]],
            'or',
            [$installSelector => ['checked' => TRUE]],
          ],
        ],
      ],
    ];
  }

}
