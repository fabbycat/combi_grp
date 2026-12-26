<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Hook;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
final readonly class CombiGrpTypeItemLifecycleHooks {

  public function __construct(
    private CombiGrpTreeManagerInterface $treeManager,
    private EntityTypeManagerInterface $entityTypeManager,
  ) {}

  #[Hook('combi_grp_predelete')]
  public function onCombiGrpPredelete(CombiGrpItemInterface $entity): void {
    $vid = $entity->getTreeRevisionId();
    if ($vid === NULL) {
      return;
    }

    $descendantVids = $this->treeManager->getDescendantRevisionIds('combi_grp', $vid);
    if ($descendantVids === []) {
      return;
    }

    $storage = $this->entityTypeManager->getStorage('combi_grp');
    $descendants = [];
    foreach ($descendantVids as $descVid) {
      $descendant = $storage->loadRevision($descVid);
      if ($descendant instanceof CombiGrpItemInterface && $descendant->id() !== $entity->id()) {
        $descendants[$descendant->id()] = $descendant;
      }
    }

    if ($descendants !== []) {
      $storage->delete($descendants);
    }
  }

}
