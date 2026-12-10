<?php

declare(strict_types=1);

namespace Drupal\combi_field\Plugin\Field\FieldFormatter;

use Drupal\combi_field\CombiFieldManagerInterface;
use Drupal\combi_grp\Plugin\Field\FieldFormatter\CombiGrpFieldFormatterBase;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides the default formatter for Combi fields.
 */
#[FieldFormatter(
  id: 'combi_field_default',
  label: new TranslatableMarkup('Combi field default'),
  field_types: ['combi_field'],
)]
final class CombiFieldFormatter extends CombiGrpFieldFormatterBase {

  /**
   * The Combi field manager service.
   *
   * @var \Drupal\combi_field\CombiFieldManagerInterface
   */
  protected CombiFieldManagerInterface $combiFieldManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->combiFieldManager = $container->get('combi_field.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function resolveCombiGrpSubfieldDefinitions(FieldDefinitionInterface $field_definition): array {
    $combiTypeId = str_replace('combi_field:', '', $field_definition->getType());
    return $this->combiFieldManager->getExpandedSubfields($combiTypeId);
  }

}
