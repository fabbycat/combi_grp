<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Plugin\Field\FieldFormatter;

use Drupal\combi_grp\Plugin\Field\FieldFormatter\CombiGrpFormatterBase;
use Drupal\combi_grp\ValueObject\CombiGrpFormatterServices;
use Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
#[FieldFormatter(
  id: 'combi_grp_nested_formatter',
  label: new TranslatableMarkup('Combi Group nested tree'),
  field_types: ['combi_grp_ref'],
)]
final class CombiGrpTypeNestedFormatter extends CombiGrpFormatterBase {

  protected CombiGrpTypeLevelResolverInterface $levelResolver;

  public function __construct(
    $plugin_id,
    $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    $label,
    $view_mode,
    array $third_party_settings,
    CombiGrpFormatterServices $combiServices,
    CombiGrpTypeLevelResolverInterface $levelResolver,
  ) {
    parent::__construct($plugin_id, $plugin_definition, $field_definition, $settings, $label, $view_mode, $third_party_settings, $combiServices);
    $this->levelResolver = $levelResolver;
  }

  /**
   *
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $plugin_id,
      $plugin_definition,
      $configuration['field_definition'],
      $configuration['settings'],
      $configuration['label'],
      $configuration['view_mode'],
      $configuration['third_party_settings'],
      $container->get(CombiGrpFormatterServices::class),
      $container->get(CombiGrpTypeLevelResolverInterface::class),
    );
  }

  /**
   *
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $elements = [];
    $storage = $this->combiServices->entityTypeManager->getStorage('combi_grp_type');

    foreach ($this->extractRootItems($items) as $delta => $entity) {
      if (!$entity instanceof CombiGrpTypeEntityInterface) {
        continue;
      }

      $bundle = $storage->load($entity->bundle());
      if ($bundle instanceof CombiGrpTypeInterface) {
        $elements[$delta] = $this->renderBranch($entity, $bundle, $langcode);
      }
    }

    return $elements;
  }

  /**
   *
   */
  private function renderBranch(CombiGrpTypeEntityInterface $entity, CombiGrpTypeInterface $bundle, string $langcode): array {
    $subgroupName = $entity->getSubgroup();
    $level = $entity->getLevel();
    $activeFields = $this->levelResolver->getFieldNamesForSubgroup($bundle->id(), $subgroupName);

    $build = $this->buildBranchContainer($bundle, $subgroupName, $level);
    $build['fields'] = $this->combiServices->displayRenderer->renderActiveFields($entity, $activeFields, $langcode);
    $build['children'] = $this->renderChildSubgroups($entity, $bundle, $langcode);

    return $build;
  }

  /**
   *
   */
  private function buildBranchContainer(CombiGrpTypeInterface $bundle, string $subgroupName, int $level): array {
    $levels = $bundle->getLevels();
    $groupLabel = isset($levels[$subgroupName]) ? $levels[$subgroupName]->label : $bundle->label();

    $container = [
      '#type' => 'container',
      '#attributes' => [
        'class' => [
          'combi-grp-branch',
          'combi-grp-level-' . $level,
          'combi-grp-subgroup-' . strtr($subgroupName, '_', '-'),
        ],
      ],
    ];

    if ($level === 0) {
      $container['icon'] = $this->combiServices->iconManager->buildIconRenderArray($bundle->getIconMediaId(), (string) $groupLabel, 32);
    }

    if ($level > 0 && $groupLabel !== '') {
      $container['heading'] = [
        '#type' => 'html_tag',
        '#tag' => 'h' . min(6, $level + 2),
        '#value' => $groupLabel,
        '#attributes' => ['class' => ['combi-grp-subgroup-title']],
      ];
    }

    return $container;
  }

  /**
   *
   */
  private function renderChildSubgroups(CombiGrpTypeEntityInterface $entity, CombiGrpTypeInterface $bundle, string $langcode): array {
    $children = [];
    foreach ($entity->getChildren() as $index => $child) {
      if ($child instanceof CombiGrpTypeEntityInterface) {
        $children[$index] = $this->renderBranch($child, $bundle, $langcode);
      }
    }
    return $children;
  }

}
