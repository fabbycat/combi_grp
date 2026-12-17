<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Hook;

use Drupal\Core\Entity\Display\EntityDisplayInterface;
use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeManagerInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 *
 */
final readonly class CombiGrpEntityLifecycleHooks {

  public function __construct(
    private CombiGrpTreeManagerInterface $treeManager,
  ) {}

  /**
 *
 */
  #[Hook('entity_insert')]
  #[Hook('entity_update')]
  public function onItemSave(EntityInterface $entity): void {
    if ($entity instanceof CombiGrpItemInterface) {
      $this->treeManager->syncItem($entity);
    }
  }

  /**
 *
 */
  #[Hook('entity_view_display_presave')]
  #[Hook('entity_form_display_presave')]
  public function onDisplayPresave(EntityInterface $entity): void {
    if (!$entity instanceof EntityDisplayInterface) {
      return;
    }

    foreach ($entity->getComponents() as $name => $options) {
      if (($options['type'] ?? '') === 'hidden') {
        $entity->removeComponent($name);
      }
    }
  }

  /**
 *
 */
  #[Hook('entity_delete')]
  public function onItemDelete(EntityInterface $entity): void {
    if ($entity instanceof CombiGrpItemInterface) {
      $this->treeManager->removeItem($entity);
      return;
    }

    if ($entity instanceof ContentEntityInterface && $entity->id() !== NULL) {
      $this->treeManager->removeHostTree($entity->getEntityTypeId(), (string) $entity->id());
    }
  }

  /**
 *
 */
  #[Hook('modules_uninstalled')]
  public function onModulesUninstalled(array $modules): void {
    if (in_array('combi_grp', $modules, TRUE) && method_exists($this->treeManager, 'dropTable')) {
      $this->treeManager->dropTable();
    }
  }

}
