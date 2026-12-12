<?php

declare(strict_types=1);

namespace Drupal\combi_field\Form;

use Drupal\combi_grp\Form\CombiGrpAdminConfigFormBase;
use Drupal\combi_grp\Plugin\CombiGrpAdminConfigManager;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures which entity types and bundles can attach Combi Fields.
 *
 * Renders the administrative settings tab at
 * '/admin/config/combi_field/bundles' on top of CombiGrpAdminConfigFormBase.
 * Iterates over all fieldable content entity types on the site, builds a
 * collapsible details fieldset with checkboxes for each bundle, and persists
 * the permitted map to 'combi_field.settings:allowed_entity_bundles'.
 *
 * When all checkboxes are left unchecked, an empty array is saved so every
 * fieldable entity type and bundle is allowed by default.
 *
 * @see \Drupal\combi_grp\Form\CombiGrpAdminConfigFormBase
 * @see \Drupal\combi_field\Service\CombiFieldDiscovery::isBundleAllowed()
 */
final class CombiFieldBundlesSettingsForm extends CombiGrpAdminConfigFormBase {

  /**
   * Constructs a CombiFieldBundlesSettingsForm object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory service.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed configuration manager service.
   * @param \Drupal\combi_grp\Plugin\CombiGrpAdminConfigManager $sectionManager
   *   The plugin manager for admin configuration sections.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager used to inspect fieldable entity types.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $bundleInfo
   *   The entity type bundle info service used to load bundle metadata.
   */
  public function __construct(
    ConfigFactoryInterface $configFactory,
    TypedConfigManagerInterface $typedConfigManager,
    CombiGrpAdminConfigManager $sectionManager,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityTypeBundleInfoInterface $bundleInfo,
  ) {
    parent::__construct($configFactory, $typedConfigManager, $sectionManager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),

      $container->get('config.typed'),
      $container->get('plugin.manager.combi_grp_admin_config'),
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
   *
   * Supplies the introductory instructions rendered at the top of the Twig
   * template ('combi-grp-admin-config-page.html.twig') without embedding raw
   * HTML markup inside the PHP form array.
   */
  protected function getPageSummary(): ?string {
    return (string) $this->t('Select which entity types and bundles are permitted to have Combi fields attached. Leave all unchecked to allow all fieldable entity types and bundles.');
  }

  /**
   * {@inheritdoc}
   *
   * Iterates over every registered entity type definition and delegates
   * building a collapsible <details> fieldset of bundle checkboxes to
   * buildEntityTypeElement().
   */
  protected function buildBaseForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('combi_field.settings');
    $saved = $config->get('allowed_entity_bundles') ?? [];
    $autoEntityTypes = $config->get('auto_allow_entity_types') ?? [];

    $form['auto_allow_new_content_types'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Automatically allow all new content types on install'),
      '#description' => $this->t('Automatically enable newly created Node content types to use Combi fields.'),
      '#default_value' => (bool) $config->get('auto_allow_new_content_types'),
    ];

    $form['auto_allow_new_bundle_types'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Automatically allow all new bundle types on install'),
      '#description' => $this->t('Automatically enable newly created bundles across all fieldable entity types.'),
      '#default_value' => (bool) $config->get('auto_allow_new_bundle_types'),
    ];

    $form['allowed_entity_bundles'] = [
      '#type' => 'container',
      '#tree' => TRUE,
    ];

    foreach ($this->entityTypeManager->getDefinitions() as $entityTypeId => $entityType) {
      $entityTypeId = (string) $entityTypeId;
      $element = $this->buildEntityTypeElement(
        $entityTypeId,
        $entityType,
        $saved[$entityTypeId] ?? [],
        in_array($entityTypeId, $autoEntityTypes, TRUE)
      );
      if ($element !== NULL) {
        $form['allowed_entity_bundles'][$entityTypeId] = $element;
      }
    }

    return $form;
  }

  /**
   * Builds collapsible details element of bundle checkboxes for an entity type.
   *
   * Skips configuration entities and non-fieldable entities (checking
   * FieldableEntityInterface) as well as any entity type that defines zero
   * bundles. Automatically opens the <details> wrapper when at least one
   * bundle is already enabled or auto-allow is turned on for this entity type,
   * so administrators can immediately see active rules.
   *
   * @param string $entityTypeId
   *   The entity type machine name (e.g. 'node', 'media', 'block_content').
   * @param \Drupal\Core\Entity\EntityTypeInterface $entityType
   *   The entity type definition object.
   * @param array<string, string> $savedBundles
   *   Currently saved bundle map for this entity type from config.
   * @param bool $autoAllowEntityType
   *   (optional) Whether newly created bundles for this entity type should be
   *   automatically permitted on install. Defaults to FALSE.
   *
   * @return array<string, mixed>|null
   *   A renderable <details> element containing bundle checkboxes, or NULL if
   *   the entity type cannot have fields attached.
   */
  protected function buildEntityTypeElement(string $entityTypeId, EntityTypeInterface $entityType, array $savedBundles, bool $autoAllowEntityType = FALSE): ?array {
    if (!$entityType->entityClassImplements(FieldableEntityInterface::class)) {
      return NULL;
    }

    $bundles = $this->bundleInfo->getBundleInfo($entityTypeId);
    if (empty($bundles)) {
      return NULL;
    }

    $defaultBundles = array_keys(array_filter($savedBundles));

    return [
      '#type' => 'details',
      '#title' => $this->t('@label (@count selected)', [
        '@label' => $entityType->getLabel(),
        '@count' => count($defaultBundles),
      ]),
      '#open' => !empty($defaultBundles) || $autoAllowEntityType,
      'auto_allow_new' => [
        '#type' => 'checkbox',
        '#title' => $this->t('Automatically allow all new @type bundles on install', [
          '@type' => $entityType->getLabel(),
        ]),
        '#default_value' => $autoAllowEntityType,
      ],
      'bundles' => [
        '#type' => 'checkboxes',
        '#title' => $this->t('Allowed @type bundles', ['@type' => $entityType->getLabel()]),
        '#options' => $this->formatBundleOptions($bundles),
        '#default_value' => $defaultBundles,
      ],
    ];
  }

  /**
   * Formats bundle metadata into readable checkbox option labels.
   *
   * @param array<string, array<string, mixed>> $bundles
   *   Bundle metadata arrays keyed by bundle machine name, as returned by
   *   EntityTypeBundleInfoInterface::getBundleInfo().
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Formatted checkbox labels displaying both the human-readable label and
   *   machine name, keyed by bundle ID.
   */
  protected function formatBundleOptions(array $bundles): array {
    $options = [];
    foreach ($bundles as $bundleId => $info) {
      $options[$bundleId] = $this->t('@label (<code>@id</code>)', [
        '@label' => $info['label'],
        '@id' => $bundleId,
      ]);
    }
    return $options;
  }

  /**
   * {@inheritdoc}
   *
   * Filters out unchecked checkbox values (which Drupal's #type => 'checkboxes'
   * submits as 0) and prunes entity types with zero selected bundles so the
   * exported YAML stays clean and an empty array continues to mean "allow all".
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $raw = $form_state->getValue('allowed_entity_bundles') ?? [];
    $cleaned = [];
    $autoEntityTypes = [];

    foreach ($raw as $entityTypeId => $data) {
      if (!empty($data['auto_allow_new'])) {
        $autoEntityTypes[] = (string) $entityTypeId;
      }
      $selected = array_filter($data['bundles'] ?? []);
      if (!empty($selected)) {
        $cleaned[$entityTypeId] = $selected;
      }
    }

    $this->config('combi_field.settings')
      ->set('auto_allow_new_content_types', (bool) $form_state->getValue('auto_allow_new_content_types'))
      ->set('auto_allow_new_bundle_types', (bool) $form_state->getValue('auto_allow_new_bundle_types'))
      ->set('auto_allow_entity_types', $autoEntityTypes)
      ->set('allowed_entity_bundles', $cleaned)
      ->save();

    parent::submitForm($form, $form_state);
  }

}
