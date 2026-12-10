<?php

declare(strict_types=1);

namespace Drupal\combi_field\Form;

use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures which entity types and bundles can use Combi Fields.
 */
final class CombiFieldBundlesSettingsForm extends ConfigFormBase {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityTypeBundleInfoInterface $bundleInfo,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('entity_type.bundle.info'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['combi_field.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'combi_field_bundles_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('combi_field.settings');
    $saved = $config->get('allowed_entity_bundles') ?? [];

    $form['help'] = [
      '#markup' => '<p>' . $this->t('Select which entity types and bundles are permitted to have Combi fields attached. Leave all unchecked to allow all fieldable entity types and bundles.') . '</p>',
    ];

    $form['allowed_entity_bundles'] = [
      '#type' => 'container',
      '#tree' => TRUE,
    ];

    foreach ($this->entityTypeManager->getDefinitions() as $entityTypeId => $entityType) {
      $entityTypeId = (string) $entityTypeId;
      if (!$entityType->entityClassImplements(FieldableEntityInterface::class)) {
        continue;
      }

      $bundles = $this->bundleInfo->getBundleInfo($entityTypeId);
      if (empty($bundles)) {
        continue;
      }

      $bundleOptions = [];
      foreach ($bundles as $bundleId => $info) {
        $bundleOptions[$bundleId] = $this->t('@label (<code>@id</code>)', [
          '@label' => $info['label'],
          '@id' => $bundleId,
        ]);
      }

      $defaultBundles = array_keys(array_filter($saved[$entityTypeId] ?? []));

      $form['allowed_entity_bundles'][$entityTypeId] = [
        '#type' => 'details',
        '#title' => $this->t('@label (@count selected)', [
          '@label' => $entityType->getLabel(),
          '@count' => count($defaultBundles),
        ]),
        '#open' => !empty($defaultBundles),
      ];

      $form['allowed_entity_bundles'][$entityTypeId]['bundles'] = [
        '#type' => 'checkboxes',
        '#title' => $this->t('Allowed @type bundles', ['@type' => $entityType->getLabel()]),
        '#options' => $bundleOptions,
        '#default_value' => $defaultBundles,
      ];
    }

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $raw = $form_state->getValue('allowed_entity_bundles') ?? [];
    $cleaned = [];

    foreach ($raw as $entityTypeId => $data) {
      $selected = array_filter($data['bundles'] ?? []);
      if (!empty($selected)) {
        $cleaned[$entityTypeId] = $selected;
      }
    }

    $this->config('combi_field.settings')
      ->set('allowed_entity_bundles', $cleaned)
      ->save();

    parent::submitForm($form, $form_state);
  }

}
