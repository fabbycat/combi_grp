<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeManagerInterface;
use Drupal\combi_grp\ValueObject\CombiGrpTreeCoordinate;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\RevisionableStorageInterface;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
final readonly class CombiGrpTreeManager implements CombiGrpTreeManagerInterface {

  public function __construct(
    private CombiGrpTreeStorage $storage,
    private EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   *
   */
  public function ensureTableExists(): void {
    $this->storage->ensureTableExists();
  }

  /**
   *
   */
  public function syncItem(CombiGrpItemInterface $item): void {
    $coord = $item->getTreeCoordinate();
    if ($coord->entityId === NULL || $coord->revisionId === NULL) {
      return;
    }

    $this->storage->deleteByRevision($coord->entityTypeId, $coord->revisionId);
    $this->storage->insertClosureRow($coord->entityTypeId, $coord->entityId, $coord->revisionId, $coord->entityId, $coord->revisionId, 0, $coord->weight);
    $this->rebuildClosureRows($item, $coord);
  }

  /**
   *
   */
  public function removeItem(CombiGrpItemInterface $item): void {
    $coord = $item->getTreeCoordinate();
    if ($coord->revisionId !== NULL) {
      $this->storage->deleteRevisionBranch($coord->entityTypeId, $coord->revisionId);
    }
  }

  /**
   *
   */
  public function removeHostTree(string $hostType, string $hostId): void {
    foreach ($this->entityTypeManager->getDefinitions() as $entityTypeId => $definition) {
      if (!$definition->entityClassImplements(CombiGrpItemInterface::class)) {
        continue;
      }

      $ids = $this->entityTypeManager->getStorage((string) $entityTypeId)->getQuery()
        ->accessCheck(FALSE)
        ->condition('host_type', $hostType)
        ->condition('host_id', $hostId)
        ->execute();

      foreach ($ids as $id) {
        $this->storage->deleteEntityAllRevisions((string) $entityTypeId, (int) $id);
      }
    }
  }

  /**
   *
   */
  public function getChildren(CombiGrpItemInterface $item): array {
    $coord = $item->getTreeCoordinate();
    if ($coord->revisionId === NULL) {
      return [];
    }

    $vids = $this->storage->selectDescendantVids($coord->entityTypeId, $coord->revisionId, 1);
    if ($vids === []) {
      return [];
    }

    $children = $this->loadOrderedRevisions($item->getEntityTypeId(), $vids, $item->language()->getId());
    usort($children, static fn(CombiGrpItemInterface $first, CombiGrpItemInterface $second): int => $first->getWeight() <=> $second->getWeight());
    return $children;
  }

  /**
   *
   */
  public function getDescendants(CombiGrpItemInterface $item, ?int $maxDepth = NULL): array {
    $vids = $this->getDescendantRevisionIds($item, $maxDepth);
    return $vids !== []
      ? $this->loadOrderedRevisions($item->getEntityTypeId(), $vids, $item->language()->getId())
      : [];
  }

  /**
   *
   */
  public function getDescendantRevisionIds(CombiGrpItemInterface $item, ?int $maxDepth = NULL): array {
    $coord = $item->getTreeCoordinate();
    return $coord->revisionId !== NULL
      ? $this->storage->selectDescendantVids($coord->entityTypeId, $coord->revisionId, NULL, $maxDepth)
      : [];
  }

  /**
   *
   */
  public function getAncestors(CombiGrpItemInterface $item): array {
    $coord = $item->getTreeCoordinate();
    if ($coord->revisionId === NULL) {
      return [];
    }

    $vids = $this->storage->selectAncestorVids($coord->entityTypeId, $coord->revisionId);
    return $vids !== []
      ? $this->loadOrderedRevisions($item->getEntityTypeId(), $vids, $item->language()->getId())
      : [];
  }

  /**
   *
   */
  public function getParent(CombiGrpItemInterface $item): ?CombiGrpItemInterface {
    $ancestors = $this->getAncestors($item);
    return $ancestors !== [] ? end($ancestors) : NULL;
  }

  /**
   *
   */
  public function getRoot(CombiGrpItemInterface $item): CombiGrpItemInterface {
    $ancestors = $this->getAncestors($item);
    return $ancestors[0] ?? $item;
  }

  /**
   *
   */
  public function hasDescendants(CombiGrpItemInterface $item): bool {
    return $this->getDescendantRevisionIds($item, 1) !== [];
  }

  /**
   *
   */
  public function getSiblings(CombiGrpItemInterface $item): array {
    return array_values(array_filter(
      $this->getAllSiblings($item),
      static fn(CombiGrpItemInterface $sibling): bool => $sibling->id() !== $item->id(),
    ));
  }

  /**
   *
   */
  public function getAllSiblings(CombiGrpItemInterface $item): array {
    $parent = $item->getParentItem();
    if ($parent !== NULL) {
      return $parent->getChildren();
    }

    $storage = $this->entityTypeManager->getStorage($item->getEntityTypeId());
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('host_type', $item->getHostType())
      ->condition('host_id', $item->getHostId())
      ->condition('host_field_name', $item->getHostFieldName())
      ->condition('level', 0)
      ->sort('weight')
      ->execute();

    $roots = $ids !== [] ? array_values($storage->loadMultiple($ids)) : [];
    return array_values(array_filter($roots, static fn(mixed $entity): bool => $entity instanceof CombiGrpItemInterface));
  }

  /**
   *
   */
  private function rebuildClosureRows(CombiGrpItemInterface $item, CombiGrpTreeCoordinate $coord): void {
    $parent = $item->getParentItem();
    if ($parent === NULL || $coord->entityId === NULL || $coord->revisionId === NULL) {
      return;
    }

    $parentCoord = $parent->getTreeCoordinate();
    if ($parentCoord->entityId === NULL || $parentCoord->revisionId === NULL) {
      return;
    }

    $this->storage->insertClosureRow($coord->entityTypeId, $parentCoord->entityId, $parentCoord->revisionId, $coord->entityId, $coord->revisionId, 1, $coord->weight);
    foreach ($this->storage->selectAncestorRows($parentCoord->entityTypeId, $parentCoord->revisionId) as $ancestor) {
      $this->storage->insertClosureRow(
        $coord->entityTypeId,
        (int) $ancestor['ancestor_id'],
        (int) $ancestor['ancestor_vid'],
        $coord->entityId,
        $coord->revisionId,
        (int) $ancestor['depth'] + 1,
        $coord->weight,
      );
    }
  }

  /**
   * @param int[] $vids
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]
   */
  private function loadOrderedRevisions(string $entityTypeId, array $vids, string $langcode): array {
    $storage = $this->entityTypeManager->getStorage($entityTypeId);
    if (!$storage instanceof RevisionableStorageInterface) {
      return [];
    }

    $loaded = [];
    foreach ($vids as $vid) {
      $revision = $storage->loadRevision($vid);
      if (!$revision instanceof CombiGrpItemInterface) {
        continue;
      }
      if ($revision->hasTranslation($langcode)) {
        $revision = $revision->getTranslation($langcode);
      }
      $loaded[] = $revision;
    }

    return $loaded;
  }

}
