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

    $level = $this->resolveContextLevel($context);
    $activeFields = $this->levelResolver->getFieldNamesForLevel($context['bundle'], $level);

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

    $level = $this->resolveContextLevel($context);
    $activeFields = $this->levelResolver->getFieldNamesForLevel($context['bundle'], $level);

    foreach (array_keys($viewDisplay->getComponents()) as $componentName) {
      if (str_starts_with($componentName, 'field_') && !in_array($componentName, $activeFields, TRUE)) {
        $viewDisplay->removeComponent($componentName);
      }
    }
  }

  /**
   *
   */
  private function resolveContextLevel(array $context): int {
    if (isset($context['entity']) && $context['entity'] instanceof CombiGrpTypeEntityInterface) {
      return $context['entity']->getLevel();
    }

    // Support explicit level view modes like "level_2" or "level_3".
    $viewMode = (string) ($context['view_mode'] ?? 'default');
    if (preg_match('/^level_(\d+)$/', $viewMode, $matches) === 1) {
      return (int) $matches[1];
    }

    return 1;
  }

}
