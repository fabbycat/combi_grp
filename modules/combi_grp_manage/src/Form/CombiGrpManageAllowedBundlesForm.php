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

  protected EntityTypeManagerInterface $entityTypeManager;

  protected EntityTypeBundleInfoInterface $bundleInfo;

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    CombiGrpSettingsInterface $combiGrpSettings,
    EntityTypeManagerInterface $entityTypeManager,
    EntityTypeBundleInfoInterface $bundleInfo,
  ) {
    parent::__construct($config_factory, $typedConfigManager, $combiGrpSettings);
    $this->entityTypeManager = $entityTypeManager;
    $this->bundleInfo = $bundleInfo;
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
      '#markup' => '<p>' . new TranslatableMarkup('Configure which entity types and bundles can have Combi Group fields attached. Leave all bundles unchecked on an entity type to allow all of its bundles by default.') . '</p>',
    ];

    $form['entity_types'] = [
      '#type' => 'container',
      '#tree' => TRUE,
    ];

    $allBundles = $this->bundleInfo->getAllBundleInfo();
    foreach ($this->getFieldableContentTypes() as $entityTypeId => $label) {
      $form['entity_types'][$entityTypeId] = $this->buildEntityTypeGroup(
        $entityTypeId,
        $label,
        $allBundles[$entityTypeId] ?? [],
        $form_state,
      );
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
      $typeId = (string) $entityTypeId;
      $allowAll = !empty($values['allow_all']);
      $bundles = array_values(array_map('strval', array_filter((array) ($values['bundles'] ?? []))));

      $policies[$typeId] = [
        'allow_all' => $allowAll,
        'allow_on_install' => $allowAll || !empty($values['allow_on_install']),
        'allow_on_create' => $allowAll || !empty($values['allow_on_create']),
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
        $types[(string) $entityTypeId] = (string) $definition->getLabel();
      }
    }
    asort($types);
    return $types;
  }

  /**
   * @param array<string, array<string, mixed>> $bundleList
   */
  private function buildEntityTypeGroup(string $entityTypeId, string $label, array $bundleList, FormStateInterface $formState): array {
    $options = [];
    foreach ($bundleList as $bundleId => $info) {
      $options[(string) $bundleId] = (string) ($info['label'] ?? $bundleId);
    }

    $policy = $this->combiGrpSettings->getHostEntityPolicy($entityTypeId);
    $wrapperId = 'combi-grp-entity-type-' . strtr($entityTypeId, '_', '-');
    $groupParents = ['entity_types', $entityTypeId];
    $checkboxParents = ['entity_types', $entityTypeId, 'bundles'];
    $selected = $this->resolveBulkCheckboxSelection($formState, $checkboxParents, $options, $policy['bundles']);

    $isOpen = $policy['allow_all'] || $policy['allow_on_install'] || $policy['allow_on_create'] || $selected !== [];
    $group = $this->buildDetailsGroup(new TranslatableMarkup('@label', ['@label' => $label]), [
      '#open' => $isOpen,
      '#tree' => TRUE,
    ]);

    $group['#prefix'] = '<div id="' . $wrapperId . '">';
    $group['#suffix'] = '</div>';
    $group += $this->buildPolicyElements($entityTypeId, $policy);

    $group['bundles'] = $options !== []
      ? [
        '#type' => 'checkboxes',
        '#title' => new TranslatableMarkup('Allowed @label bundles', ['@label' => strtolower($label)]),
        '#options' => $options,
        '#default_value' => $selected,
      ]
      : [
        '#type' => 'item',
        '#title' => new TranslatableMarkup('Allowed @label bundles', ['@label' => strtolower($label)]),
        '#markup' => '<em>' . new TranslatableMarkup('No bundles exist yet for this entity type.') . '</em>',
      ];

    $optionKeys = array_map('strval', array_keys($options));
    $group['bulk_actions'] = $this->buildBulkCheckboxActions($entityTypeId, $groupParents, $checkboxParents, $optionKeys, $wrapperId);
    return $group;
  }

  /**
   *
   */
  private function buildPolicyElements(string $entityTypeId, array $policy): array {
    $allowAllSelector = ':input[name="entity_types[' . $entityTypeId . '][allow_all]"]';

    return [
      'allow_all' => [
        '#type' => 'checkbox',
        '#title' => new TranslatableMarkup('Allow all new bundles'),
        '#description' => new TranslatableMarkup('Automatically allow bundles created when modules or configurations are installed, as well as newly created bundles.'),
        '#default_value' => $policy['allow_all'],
      ],
      'allow_on_install' => [
        '#type' => 'checkbox',
        '#title' => new TranslatableMarkup('Allow bundles on install'),
        '#description' => new TranslatableMarkup('Automatically allow bundles created when modules or configurations are installed.'),
        '#default_value' => $policy['allow_on_install'],
        '#states' => ['disabled' => [$allowAllSelector => ['checked' => TRUE]]],
      ],
      'allow_on_create' => [
        '#type' => 'checkbox',
        '#title' => new TranslatableMarkup('Allow bundles on creation'),
        '#description' => new TranslatableMarkup('Automatically allow new bundles when created through the UI or API.'),
        '#default_value' => $policy['allow_on_create'],
        '#states' => ['disabled' => [$allowAllSelector => ['checked' => TRUE]]],
      ],
    ];
  }

}
