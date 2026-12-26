<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\Field\FieldFormatter;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\ValueObject\CombiGrpFormatterServices;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
abstract class CombiGrpFormatterBase extends FormatterBase {

  public function __construct(
    $plugin_id,
    $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    $label,
    $view_mode,
    array $third_party_settings,
    protected readonly CombiGrpFormatterServices $combiServices,
  ) {
    parent::__construct($plugin_id, $plugin_definition, $field_definition, $settings, $label, $view_mode, $third_party_settings);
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
      CombiGrpFormatterServices::fromContainer($container),
    );
  }

  /**
   *
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    return str_starts_with($field_definition->getType(), 'combi_grp_ref');
  }

  /**
   * Extracts valid CombiGrpItemInterface entities keyed by field delta.
   *
   * @return array<int, \Drupal\combi_grp\Contract\CombiGrpItemInterface>
   */
  protected function extractRootItems(FieldItemListInterface $items): array {
    $roots = [];
    foreach ($items as $delta => $item) {
      $entity = $item->entity ?? NULL;
      if ($entity instanceof CombiGrpItemInterface) {
        $roots[(int) $delta] = $entity;
      }
    }
    return $roots;
  }

}
