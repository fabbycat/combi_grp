<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Plugin\Field\FieldFormatter;

use Drupal\combi_grp\Contract\CombiGrpTreeBuilderInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\Plugin\Field\FieldFormatter\EntityReferenceFormatterBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
#[FieldFormatter(
  id: 'combi_grp_nested_formatter',
  label: new TranslatableMarkup('Combi Group Nested Tree'),
  field_types: ['combi_grp_ref'],
)]
final class CombiGrpTypeNestedFormatter extends EntityReferenceFormatterBase implements ContainerFactoryPluginInterface {

  // Add to imports at the top of CombiGrpTypeNestedFormatter.php:

  /**
   * Use Drupal\combi_grp\Contract\CombiGrpTreeBuilderInterface;.
   */
  public function __construct(
    string $plugin_id,
    mixed $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    string $label,
    string $view_mode,
    array $third_party_settings,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly CombiGrpTypeLevelResolverInterface $levelResolver,
    private readonly CombiGrpTreeBuilderInterface $treeBuilder,
  ) {
    parent::__construct($plugin_id, $plugin_definition, $field_definition, $settings, $label, $view_mode, $third_party_settings);
  }

  /**
   *
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      (string) $plugin_id,
      $plugin_definition,
      $configuration['field_definition'],
      $configuration['settings'],
      (string) $configuration['label'],
      (string) $configuration['view_mode'],
      $configuration['third_party_settings'],
      $container->get(EntityTypeManagerInterface::class),
      $container->get(CombiGrpTypeLevelResolverInterface::class),
      $container->get(CombiGrpTreeBuilderInterface::class),
    );
  }

  /**
   *
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $elements = [];

    foreach ($this->getEntitiesToView($items, $langcode) as $delta => $entity) {
      if (!$entity instanceof CombiGrpTypeEntityInterface) {
        continue;
      }

      $bundle = $this->entityTypeManager->getStorage('combi_grp_type')->load($entity->bundle());
      if (!$bundle instanceof CombiGrpTypeInterface) {
        continue;
      }

      $elements[$delta] = $this->renderBranch($entity, $bundle, $langcode);
    }

    return $elements;
  }

  /**
   *
   */
  private function renderBranch(CombiGrpTypeEntityInterface $entity, CombiGrpTypeInterface $bundle, string $langcode): array {
    $subgroupName = $entity->getSubgroup();
    $level = $entity->getLevel();

    $build = [
      '#type' => 'container',
      '#attributes' => [
        'class' => [
          'combi-grp-item',
          'combi-grp-bundle--' . $bundle->id(),
          'combi-grp-subgroup--' . $subgroupName,
          'combi-grp-level--' . $level,
        ],
      ],
    ];

    // 1. Render active fields for this subgroup using its EntityViewDisplay.
    $viewDisplay = EntityViewDisplay::collectRenderDisplay($entity, 'default');
    $activeFields = $this->levelResolver->getFieldNamesForSubgroup($bundle->id(), $subgroupName);

    // Hide editorial base fields from front-end rendering unless explicitly configured.
    foreach (['uid', 'created', 'changed', 'revision_log_message'] as $baseComponent) {
      $viewDisplay->removeComponent($baseComponent);
    }

    foreach (array_keys($viewDisplay->getComponents()) as $componentName) {
      if (str_starts_with($componentName, 'field_') && !in_array($componentName, $activeFields, TRUE)) {
        $viewDisplay->removeComponent($componentName);
      }
    }

    // Ensure every active field for this subgroup renders with its default formatter,
    // even if Manage display hasn't been explicitly saved yet.
    foreach ($activeFields as $activeField) {
      if ($viewDisplay->getComponent($activeField) === NULL) {
        $viewDisplay->setComponent($activeField, []);
      }
    }

    $build['fields'] = $viewDisplay->build($entity);

    // 2. Group direct children by their subgroup machine name and render recursively.
    $childrenBySubgroup = $this->treeBuilder->groupChildrenBySubgroup($entity);
    foreach ($entity->getChildren() as $child) {
      if ($child instanceof CombiGrpTypeEntityInterface) {
        $childrenBySubgroup[$child->getSubgroup()][] = $child;
      }
    }

    if ($childrenBySubgroup !== []) {
      $build['subgroups'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['combi-grp-subgroups']],
      ];

      $levelDefs = $bundle->getLevels();
      foreach ($childrenBySubgroup as $childSubgroup => $childEntities) {
        $def = $levelDefs[$childSubgroup] ?? NULL;
        $build['subgroups'][$childSubgroup] = [
          '#type' => 'container',
          '#attributes' => [
            'class' => ['combi-grp-subgroup-wrapper', 'combi-grp-subgroup-wrapper--' . $childSubgroup],
          ],
          'heading' => $def !== NULL ? [
            '#type' => 'html_tag',
            '#tag' => 'h' . min(6, $def->level + 2),
            '#value' => $def->label,
            '#attributes' => ['class' => ['combi-grp-subgroup-title']],
          ] : [],
        ];

        foreach ($childEntities as $idx => $childEntity) {
          if ($childEntity instanceof CombiGrpTypeEntityInterface) {
            $build['subgroups'][$childSubgroup]['items'][$idx] = $this->renderBranch($childEntity, $bundle, $langcode);
          }
        }
      }
    }

    return $build;
  }

}
