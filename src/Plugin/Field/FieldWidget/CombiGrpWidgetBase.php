<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\Field\FieldWidget;

use Drupal\combi_grp\ValueObject\CombiGrpWidgetServices;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
abstract class CombiGrpWidgetBase extends WidgetBase {

  public function __construct(
    $plugin_id,
    $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    array $third_party_settings,
    protected readonly CombiGrpWidgetServices $combiServices,
  ) {
    parent::__construct($plugin_id, $plugin_definition, $field_definition, $settings, $third_party_settings);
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
      $configuration['third_party_settings'],
      CombiGrpWidgetServices::fromContainer($container),
    );
  }

  /**
   *
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    return str_starts_with($field_definition->getType(), 'combi_grp_ref');
  }

  /**
   *
   */
  protected function resolveTargetBundleId(): string {
    $handlerSettings = (array) $this->getFieldSetting('handler_settings');
    $targetBundles = (array) ($handlerSettings['target_bundles'] ?? []);
    if ($targetBundles !== []) {
      return (string) reset($targetBundles);
    }

    $fieldType = $this->fieldDefinition->getType();
    return str_contains($fieldType, ':') ? explode(':', $fieldType, 2)[1] : '';
  }

  /**
   *
   */
  protected function getTreeStateKey(int $delta): string {
    return 'combi_grp_tree_state:' . $this->fieldDefinition->getName() . ':' . $delta;
  }

  /**
   *
   */
  public static function ajaxRefreshTree(array &$form, FormStateInterface $form_state): array {
    $trigger = $form_state->getTriggeringElement();
    $parents = array_slice((array) ($trigger['#array_parents'] ?? []), 0, 3);
    return NestedArray::getValue($form, $parents) ?? $form;
  }

}
