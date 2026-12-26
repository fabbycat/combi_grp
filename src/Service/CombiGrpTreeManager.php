<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeManagerInterface;
use Drupal\combi_grp\Install\Schema;
use Drupal\combi_grp\ValueObject\CombiGrpTreeCoordinate;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\RevisionableStorageInterface;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
final class CombiGrpTreeManager implements CombiGrpTreeManagerInterface {

  private const TABLE = 'combi_grp_tree';

  private bool $tableVerified = FALSE;

  public function __construct(
    private readonly Connection $database,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   *
   */
  public function ensureTableExists(): void {
    if ($this->tableVerified) {
      return;
    }

    $schemaApi = $this->database->schema();
    if (!$schemaApi->tableExists(self::TABLE)) {
      $definition = (new Schema())->buildSchema()[self::TABLE];
      $schemaApi->createTable(self::TABLE, $definition);
    }

    $this->tableVerified = TRUE;
  }

  /**
   *
   */
  public function syncItem(CombiGrpItemInterface $item): void {
    $this->ensureTableExists();
    $coord = $item->getTreeCoordinate();
    if ($coord->entityId === NULL || $coord->revisionId === NULL) {
      return;
    }

    $this->deleteByRevision($coord->entityTypeId, $coord->revisionId);
    $this->insertClosureRow(
      $coord->entityTypeId,
      $coord->entityId,
      $coord->revisionId,
      $coord->entityId,
      $coord->revisionId,
      0,
      $coord->weight,
    );

    $this->rebuildClosureRows($item, $coord);
  }

  /**
   *
   */
  public function deleteItem(CombiGrpItemInterface $item): void {
    $this->ensureTableExists();
    $coord = $item->getTreeCoordinate();
    if ($coord->revisionId === NULL) {
      return;
    }

    $revisionCondition = $this->database->condition('OR')
      ->condition('ancestor_vid', $coord->revisionId)
      ->condition('descendant_vid', $coord->revisionId);

    $this->database->delete(self::TABLE)
      ->condition('entity_type', $coord->entityTypeId)
      ->condition($revisionCondition)
      ->execute();
  }

  /**
   *
   */
  public function deleteEntityAllRevisions(string $entityTypeId, int $entityId): void {
    $this->ensureTableExists();
    $entityCondition = $this->database->condition('OR')
      ->condition('ancestor_id', $entityId)
      ->condition('descendant_id', $entityId);

    $this->database->delete(self::TABLE)
      ->condition('entity_type', $entityTypeId)
      ->condition($entityCondition)
      ->execute();
  }

  /**
   *
   */
  public function getChildren(CombiGrpItemInterface $item): array {
    $this->ensureTableExists();
    $coord = $item->getTreeCoordinate();
    if ($coord->revisionId === NULL) {
      return [];
    }

    $vids = $this->database->select(self::TABLE, 't')
      ->fields('t', ['descendant_vid'])
      ->condition('entity_type', $coord->entityTypeId)
      ->condition('ancestor_vid', $coord->revisionId)
      ->condition('depth', 1)
      ->orderBy('weight')
      ->execute()
      ->fetchCol();

    if ($vids === []) {
      return [];
    }

    $children = $this->loadOrderedRevisions($item->getEntityTypeId(), array_map('intval', $vids), $item->language()->getId());
    usort(
      $children,
      static fn(CombiGrpItemInterface $first, CombiGrpItemInterface $second): int => $first->getWeight() <=> $second->getWeight(),
    );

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
    $this->ensureTableExists();
    $coord = $item->getTreeCoordinate();
    if ($coord->revisionId === NULL) {
      return [];
    }

    $query = $this->database->select(self::TABLE, 't')
      ->fields('t', ['descendant_vid'])
      ->condition('entity_type', $coord->entityTypeId)
      ->condition('ancestor_vid', $coord->revisionId)
      ->condition('depth', 0, '>');

    if ($maxDepth !== NULL && $maxDepth > 0) {
      $query->condition('depth', $maxDepth, '<=');
    }

    return array_map('intval', $query->orderBy('depth')->orderBy('weight')->execute()->fetchCol());
  }

  /**
   *
   */
  public function getAncestors(CombiGrpItemInterface $item): array {
    $this->ensureTableExists();
    $coord = $item->getTreeCoordinate();
    if ($coord->revisionId === NULL) {
      return [];
    }

    $vids = $this->database->select(self::TABLE, 't')
      ->fields('t', ['ancestor_vid'])
      ->condition('entity_type', $coord->entityTypeId)
      ->condition('descendant_vid', $coord->revisionId)
      ->condition('depth', 0, '>')
      ->orderBy('depth', 'DESC')
      ->execute()
      ->fetchCol();

    if ($vids === []) {
      return [];
    }

    return $this->loadOrderedRevisions($item->getEntityTypeId(), array_map('intval', $vids), $item->language()->getId());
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
  public function removeItem(CombiGrpItemInterface $item): void {
    $this->deleteItem($item);
  }

  /**
   *
   */
  public function removeHostTree(string $hostType, string $hostId): void {
    $this->ensureTableExists();
    $entityTypeIds = [];

    foreach ($this->entityTypeManager->getDefinitions() as $entityTypeId => $definition) {
      if ($definition->entityClassImplements(CombiGrpItemInterface::class)) {
        $entityTypeIds[] = (string) $entityTypeId;
      }
    }

    foreach ($entityTypeIds as $entityTypeId) {
      $storage = $this->entityTypeManager->getStorage($entityTypeId);
      $ids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('host_type', $hostType)
        ->condition('host_id', $hostId)
        ->execute();

      foreach ($ids as $id) {
        $this->deleteEntityAllRevisions($entityTypeId, (int) $id);
      }
    }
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
  public function hasDescendants(CombiGrpItemInterface $item): bool {
    $this->ensureTableExists();
    $coord = $item->getTreeCoordinate();
    if ($coord->revisionId === NULL) {
      return FALSE;
    }

    $count = $this->database->select(self::TABLE, 't')
      ->condition('entity_type', $coord->entityTypeId)
      ->condition('ancestor_vid', $coord->revisionId)
      ->condition('depth', 0, '>')
      ->countQuery()
      ->execute()
      ->fetchField();

    return (int) $count > 0;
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

    $this->insertClosureRow(
      $coord->entityTypeId,
      $parentCoord->entityId,
      $parentCoord->revisionId,
      $coord->entityId,
      $coord->revisionId,
      1,
      $coord->weight,
    );

    foreach ($this->getAncestorRows($parentCoord->entityTypeId, $parentCoord->revisionId) as $ancestor) {
      $this->insertClosureRow(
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
   *
   */
  private function deleteByRevision(string $entityTypeId, int $revisionId): void {
    $this->database->delete(self::TABLE)
      ->condition('entity_type', $entityTypeId)
      ->condition('descendant_vid', $revisionId)
      ->execute();
  }

  /**
   *
   */
  private function insertClosureRow(
    string $entityTypeId,
    int $ancestorId,
    int $ancestorVid,
    int $descendantId,
    int $descendantVid,
    int $depth,
    int $weight,
  ): void {
    $this->database->insert(self::TABLE)
      ->fields([
        'entity_type' => $entityTypeId,
        'ancestor_id' => $ancestorId,
        'ancestor_vid' => $ancestorVid,
        'descendant_id' => $descendantId,
        'descendant_vid' => $descendantVid,
        'depth' => $depth,
        'weight' => $weight,
      ])
      ->execute();
  }

  /**
   * @return array<int, array<string, mixed>>
   */
  private function getAncestorRows(string $entityTypeId, int $descendantVid): array {
    return $this->database->select(self::TABLE, 't')
      ->fields('t', ['ancestor_id', 'ancestor_vid', 'depth'])
      ->condition('entity_type', $entityTypeId)
      ->condition('descendant_vid', $descendantVid)
      ->condition('depth', 0, '>')
      ->execute()
      ->fetchAll();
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
