<?php

declare(strict_types=1);

namespace Drupal\combi_grp_search\Plugin\search_api\processor;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpRollupExtractorInterface;
use Drupal\combi_grp\ValueObject\CombiGrpRollupOptions;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\PluginFormInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\search_api\Attribute\SearchApiProcessor;
use Drupal\search_api\Datasource\DatasourceInterface;
use Drupal\search_api\Item\ItemInterface;
use Drupal\search_api\Plugin\PluginFormTrait;
use Drupal\search_api\Processor\ProcessorPluginBase;
use Drupal\search_api\Processor\ProcessorProperty;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
#[SearchApiProcessor(
  id: 'combi_grp_search_recursive_rollup',
  label: new TranslatableMarkup('Combi Group Recursive Rollup'),
  description: new TranslatableMarkup('Recursively extracts and rolls up field text across nested Combi Group subgroups into a single searchable property.'),
  stages: [
    'add_properties' => 0,
  ],
)]
final class CombiGrpSearchRecursiveRollup extends ProcessorPluginBase implements PluginFormInterface {

  use PluginFormTrait;

  private const string PROPERTY_NAME = 'combi_grp_rollup_text';

  protected CombiGrpRollupExtractorInterface $rollupExtractor;

  /**
   *
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->rollupExtractor = $container->get(CombiGrpRollupExtractorInterface::class);
    return $instance;
  }

  /**
   *
   */
  public function defaultConfiguration(): array {
    return [
      'max_depth' => 0,
      'include_subgroups' => '',
      'exclude_fields' => '',
    ] + parent::defaultConfiguration();
  }

  /**
   *
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form['#parents'] ??= [];
    $form_state->setCached(FALSE);
    $form['max_depth'] = [
      '#type' => 'number',
      '#title' => new TranslatableMarkup('Maximum traversal depth'),
      '#description' => new TranslatableMarkup('Maximum nested subgroup depth to index (0 = unlimited).'),
      '#default_value' => (int) $this->configuration['max_depth'],
      '#min' => 0,
      '#step' => 1,
    ];

    $form['include_subgroups'] = [
      '#type' => 'textfield',
      '#title' => new TranslatableMarkup('Included subgroup machine names'),
      '#description' => new TranslatableMarkup('Optional comma-separated list of subgroup machine names to index (leave empty to index all subgroups).'),
      '#default_value' => (string) $this->configuration['include_subgroups'],
    ];

    $form['exclude_fields'] = [
      '#type' => 'textfield',
      '#title' => new TranslatableMarkup('Excluded field machine names'),
      '#description' => new TranslatableMarkup('Optional comma-separated list of field names (e.g. <code>field_internal_notes</code>) to exclude from search indexing.'),
      '#default_value' => (string) $this->configuration['exclude_fields'],
    ];

    return $form;
  }

  /**
   *
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    if (!isset($form['max_depth'])) {
      return;
    }

    $this->setConfiguration([
      'max_depth' => max(0, (int) $form_state->getValue('max_depth')),
      'include_subgroups' => trim((string) $form_state->getValue('include_subgroups')),
      'exclude_fields' => trim((string) $form_state->getValue('exclude_fields')),
    ]);
  }

  /**
   *
   */
  public function getPropertyDefinitions(?DatasourceInterface $datasource = NULL): array {
    if ($datasource !== NULL) {
      return [];
    }

    return [
      self::PROPERTY_NAME => new ProcessorProperty([
        'label' => new TranslatableMarkup('Combi Group rolled-up text'),
        'description' => new TranslatableMarkup('Combined text across all nested Combi Group levels and subgroups.'),
        'type' => 'text',
        'processor_id' => $this->getPluginId(),
      ]),
    ];
  }

  /**
   *
   */
  public function addFieldValues(ItemInterface $item): void {
    $entity = $item->getOriginalObject()?->getValue();
    if (!$entity instanceof FieldableEntityInterface) {
      return;
    }

    $maxDepth = (int) $this->configuration['max_depth'];
    $options = new CombiGrpRollupOptions(
      maxDepth: $maxDepth > 0 ? $maxDepth : NULL,
      includeSubgroups: $this->parseCsvList((string) $this->configuration['include_subgroups']),
      excludeFields: $this->parseCsvList((string) $this->configuration['exclude_fields']),
    );

    $rolledUpText = $entity instanceof CombiGrpItemInterface
      ? $this->rollupExtractor->flattenBranchText($entity, $options)
      : $this->rollupExtractor->flattenHostEntityText($entity, $options);

    if ($rolledUpText === '') {
      return;
    }

    foreach ($this->getFieldsHelper()->filterForPropertyPath($item->getFields(), NULL, self::PROPERTY_NAME) as $field) {
      $field->addValue($rolledUpText);
    }

  }

  /**
   * @return string[]
   */

  /**
   * @return string[]
   */
  private function parseCsvList(string $csv): array {
    if (trim($csv) === '') {
      return [];
    }
    return array_values(array_filter(array_map('trim', explode(',', $csv)), static fn(string $item): bool => $item !== ''));
  }

}
