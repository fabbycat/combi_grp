<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldConfigInterface;
use Drupal\Core\Hook\Attribute\Hook;

final readonly class CombiGrpTypeFieldInfoHooks {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
  ) {}

  #[Hook('field_config_create')]
  #[Hook('field_config_presave')]
  public function preconfigureDerivedBundle(FieldConfigInterface $fieldConfig): void {
    $fieldType = $fieldConfig->getType();
    if (!str_starts_with($fieldType, 'combi_grp_ref:')) {
      return;
    }

    $bundleId = substr($fieldType, strlen('combi_grp_ref:'));
    if ($bundleId !== '') {
      $settings = $fieldConfig->getSettings();
      $settings['handler'] = 'default:combi_grp';
      $settings['handler_settings']['target_bundles'] = [$bundleId => $bundleId];
      $fieldConfig->setSettings($settings);
    }
  }

  #[Hook('field_formatter_info_alter')]
  public function formatterInfoAlter(array &$info): void {
    if (!isset($info['combi_grp_nested_formatter'])) {
      return;
    }

    $bundles = $this->entityTypeManager->getStorage('combi_grp_type')->loadMultiple();
    foreach (array_keys($bundles) as $bundleId) {
      $info['combi_grp_nested_formatter']['field_types'][] = 'combi_grp_ref:' . $bundleId;
    }
  }

  #[Hook('field_widget_info_alter')]
  public function widgetInfoAlter(array &$info): void {
    if (!isset($info['combi_grp_nested_widget'])) {
      return;
    }

    $bundles = $this->entityTypeManager->getStorage('combi_grp_type')->loadMultiple();
    foreach (array_keys($bundles) as $bundleId) {
      $info['combi_grp_nested_widget']['field_types'][] = 'combi_grp_ref:' . $bundleId;
    }
  }

}
