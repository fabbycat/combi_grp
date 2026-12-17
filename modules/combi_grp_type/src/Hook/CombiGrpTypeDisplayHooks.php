<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Hook;

use Drupal\combi_grp_type\Contract\CombiGrpTypeEntityInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeLevelResolverInterface;
use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 *
 */
final readonly class CombiGrpTypeDisplayHooks {

  public function __construct(
    private CombiGrpTypeLevelResolverInterface $levelResolver,
  ) {}

  /**
 *
 */
  #[Hook('entity_form_display_alter')]
  public function alterFormDisplay(EntityFormDisplayInterface $formDisplay, array $context): void {
    if ($context['entity_type'] !== 'combi_grp') {
      return;
    }

    $activeFields = $this->resolveActiveFields($context);

    foreach (array_keys($formDisplay->getComponents()) as $componentName) {
      if (str_starts_with($componentName, 'field_') && !in_array($componentName, $activeFields, TRUE)) {
        $formDisplay->removeComponent($componentName);
      }
    }
  }

  /**
 *
 */
  #[Hook('entity_view_display_alter')]
  public function alterViewDisplay(EntityViewDisplayInterface $viewDisplay, array $context): void {
    if ($context['entity_type'] !== 'combi_grp') {
      return;
    }

    $activeFields = $this->resolveActiveFields($context);

    foreach (array_keys($viewDisplay->getComponents()) as $componentName) {
      if (str_starts_with($componentName, 'field_') && !in_array($componentName, $activeFields, TRUE)) {
        $viewDisplay->removeComponent($componentName);
      }
    }
  }

  /**
   * @return string[]
   */
  private function resolveActiveFields(array $context): array {
    $bundle = (string) $context['bundle'];

    // 1. Prefer the exact subgroup machine name when a concrete entity is in context.
    if (isset($context['entity']) && $context['entity'] instanceof CombiGrpTypeEntityInterface) {
      return $this->levelResolver->getFieldNamesForSubgroup($bundle, $context['entity']->getSubgroup());
    }

    // 2. Support explicit subgroup view modes (e.g. "subgroup_address").
    $viewMode = (string) ($context['view_mode'] ?? 'default');
    if (str_starts_with($viewMode, 'subgroup_')) {
      $subgroupName = substr($viewMode, strlen('subgroup_'));
      return $this->levelResolver->getFieldNamesForSubgroup($bundle, $subgroupName);
    }

    // 3. Support explicit numeric level view modes (e.g. "level_1").
    if (preg_match('/^level_(\d+)$/', $viewMode, $matches) === 1) {
      return $this->levelResolver->getFieldNamesForLevel($bundle, (int) $matches[1]);
    }

    // 4. Default to root (Level 0) fields.
    return $this->levelResolver->getFieldNamesForSubgroup($bundle, 'root');
  }

}
