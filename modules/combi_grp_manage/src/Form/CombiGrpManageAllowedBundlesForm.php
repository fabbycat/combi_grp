<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\combi_grp\Form\CombiGrpSettingsFormBase;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
final class CombiGrpManageAllowedBundlesForm extends CombiGrpSettingsFormBase {

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    CombiGrpSettingsInterface $combiGrpSettings,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityTypeBundleInfoInterface $bundleInfo,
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
      $container->get(EntityTypeManagerInterface::class),
      $container->get(EntityTypeBundleInfoInterface::class),
    );
  }

  /**
   *
   */
  public function getFormId(): string {
    return 'combi_grp_manage_allowed_bundles_form';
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
      '#markup' => '<p>' . new TranslatableMarkup('Configure which entity types and bundles can have Combi Group fields attached.') . '</p>',
    ];

    $form['entity_types'] = [
      '#type' => 'container',
      '#tree' => TRUE,
    ];

    foreach ($this->getFieldableContentTypes() as $entityTypeId => $label) {
      $group = $this->buildEntityTypeGroup($entityTypeId, $label);
      if ($group !== []) {
        $form['entity_types'][$entityTypeId] = $group;
      }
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
    foreach ((array) $form_state->getValue('entity_types') as $entityTypeId => $values) {
      $allowAll = !empty($values['allow_all']);
      $bundles = $allowAll
        ? array_map('strval', array_keys($this->bundleInfo->getBundleInfo((string) $entityTypeId)))
        : array_values(array_map('strval', array_filter((array) ($values['bundles'] ?? []))));

      $policies[(string) $entityTypeId] = [
        'allow_all' => $allowAll,
        'allow_on_install' => !empty($values['allow_on_install']),
        'allow_on_create' => !empty($values['allow_on_create']),
        'bundles' => $bundles,
      ];
    }

    $this->config($this->getPrimaryConfigName())
      ->set('host_bundle_policies', $policies)
      ->save();
  }

  /**
   * @return array<string, string>
   */
  private function getFieldableContentTypes(): array {
    $types = [];
    foreach ($this->entityTypeManager->getDefinitions() as $entityTypeId => $definition) {
      if ($entityTypeId !== 'combi_grp' && $definition instanceof ContentEntityTypeInterface && $definition->get('field_ui_base_route')) {
        $types[$entityTypeId] = (string) $definition->getLabel();
      }
    }
    asort($types);
    return $types;
  }

  /**
   *
   */
  private function buildEntityTypeGroup(string $entityTypeId, string $label): array {
    $options = [];
    foreach ($this->bundleInfo->getBundleInfo($entityTypeId) as $bundleId => $info) {
      $options[(string) $bundleId] = (string) ($info['label'] ?? $bundleId);
    }
    if ($options === []) {
      return [];
    }

    $policy = $this->combiGrpSettings->getHostEntityPolicy($entityTypeId);
    $isOpen = $policy['allow_all'] || $policy['allow_on_install'] || $policy['allow_on_create'] || $policy['bundles'] !== [];
    $group = $this->buildDetailsGroup(new TranslatableMarkup('@label', ['@label' => $label]), $isOpen);
    $group += $this->buildPolicyElements($entityTypeId, $policy);

    $group['bundles'] = [
      '#type' => 'checkboxes',
      '#title' => new TranslatableMarkup('Allowed @label bundles', ['@label' => strtolower($label)]),
      '#options' => $options,
      '#default_value' => $policy['allow_all'] ? array_keys($options) : $policy['bundles'],
      '#states' => [
        'disabled' => [':input[name="entity_types[' . $entityTypeId . '][allow_all]"]' => ['checked' => TRUE]],
      ],
    ];

    return $group;
  }

  /**
   *
   */
  private function buildPolicyElements(string $entityTypeId, array $policy): array {
    $allowAllSelector = ':input[name="entity_types[' . $entityTypeId . '][allow_all]"]';
    $installSelector = ':input[name="entity_types[' . $entityTypeId . '][allow_on_install]"]';

    return [
      'allow_all' => [
        '#type' => 'checkbox',
        '#title' => new TranslatableMarkup('Allow all bundles'),
        '#description' => new TranslatableMarkup('Automatically allow all existing bundles plus any bundles added on module install or creation.'),
        '#default_value' => $policy['allow_all'],
      ],
      'allow_on_install' => [
        '#type' => 'checkbox',
        '#title' => new TranslatableMarkup('Allow bundles on install'),
        '#description' => new TranslatableMarkup('Automatically allow bundles created when modules or configuration are installed, as well as newly created bundles.'),
        '#default_value' => $policy['allow_on_install'],
        '#states' => ['disabled' => [$allowAllSelector => ['checked' => TRUE]]],
      ],
      'allow_on_create' => [
        '#type' => 'checkbox',
        '#title' => new TranslatableMarkup('Allow bundles on creation'),
        '#description' => new TranslatableMarkup('Automatically allow new bundles when created through the UI or API.'),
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
