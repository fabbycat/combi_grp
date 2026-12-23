<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Install\Schema;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Drupal\Core\Entity\RevisionableStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\combi_grp\Event\CombiGrpItemSyncedEvent;
use Drupal\combi_grp\Event\CombiGrpItemRemovedEvent;
use Drupal\combi_grp\Contract\CombiGrpTreeManagerInterface;
use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\CombiGrpTreeEvents;

/**
 * Add this property to CombiGrpTreeManager (note: remove `readonly` from the class
 *declaration so `$tableChecked` can be cached in memory per request):
 */
final class CombiGrpTreeManager implements CombiGrpTreeManagerInterface {

  private bool $tableChecked = FALSE;

  public function __construct(
    private readonly Connection $database,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly EventDispatcherInterface $eventDispatcher,
  ) {}

  /**
   *
   */
  public function ensureTableExists(): void {
    if ($this->tableChecked) {
      return;
    }

    $schema = $this->database->schema();
    if (!$schema->tableExists('combi_grp_tree')) {
      $schema->createTable('combi_grp_tree', (new Schema())->schema()['combi_grp_tree']);
    }

    $this->tableChecked = TRUE;
  }

  /**
   *
   */
  public function dropTable(): void {
    $schema = $this->database->schema();
    if ($schema->tableExists('combi_grp_tree')) {
      $schema->dropTable('combi_grp_tree');
    }
    $this->tableChecked = FALSE;
  }

  /**
   *
   */
  public function syncItem(CombiGrpItemInterface $item): void {
    $this->ensureTableExists();
    $coord = $item->getTreeCoordinate();

    $this->database->delete('combi_grp_tree')
      ->condition('entity_type_id', $coord->entityTypeId)
      ->condition('descendant_vid', $coord->revisionId)
      ->execute();

    $insert = $this->database->insert('combi_grp_tree')
      ->fields([
        'entity_type_id',
        'ancestor_id',
        'ancestor_vid',
        'descendant_id',
        'descendant_vid',
        'depth',
        'host_type',
        'host_id',
        'host_field_name',
      ]);

    $insert->values([
      'entity_type_id' => $coord->entityTypeId,
      'ancestor_id' => $coord->entityId,
      'ancestor_vid' => $coord->revisionId,
      'descendant_id' => $coord->entityId,
      'descendant_vid' => $coord->revisionId,
      'depth' => 0,
      'host_type' => $coord->hostType,
      'host_id' => $coord->hostId,
      'host_field_name' => $coord->hostFieldName,
    ]);

    if ($coord->parentRevisionId !== NULL) {
      $ancestors = $this->database->select('combi_grp_tree', 't')
        ->fields('t', ['ancestor_id', 'ancestor_vid', 'depth'])
        ->condition('entity_type_id', $coord->entityTypeId)
        ->condition('descendant_vid', $coord->parentRevisionId)
        ->execute()
        ->fetchAll();

      foreach ($ancestors as $row) {
        $insert->values([
          'entity_type_id' => $coord->entityTypeId,
          'ancestor_id' => (int) $row->ancestor_id,
          'ancestor_vid' => (int) $row->ancestor_vid,
          'descendant_id' => $coord->entityId,
          'descendant_vid' => $coord->revisionId,
          'depth' => ((int) $row->depth) + 1,
          'host_type' => $coord->hostType,
          'host_id' => $coord->hostId,
          'host_field_name' => $coord->hostFieldName,
        ]);
      }
    }

    $insert->execute();
    $this->eventDispatcher->dispatch(new CombiGrpItemSyncedEvent($item), CombiGrpTreeEvents::ITEM_SYNCED);
  }

  /**
   *
   */
  public function removeItem(CombiGrpItemInterface $item): void {
    $this->ensureTableExists();
    $coord = $item->getTreeCoordinate();

    $or = $this->database->condition('OR')
      ->condition('ancestor_vid', $coord->revisionId)
      ->condition('descendant_vid', $coord->revisionId);

    $this->database->delete('combi_grp_tree')
      ->condition('entity_type_id', $coord->entityTypeId)
      ->condition($or)
      ->execute();

    $this->eventDispatcher->dispatch(new CombiGrpItemRemovedEvent($coord), CombiGrpTreeEvents::ITEM_REMOVED);
  }

  /**
   *
   */
  public function removeHostTree(string $hostType, string $hostId): void {
    if (!$this->database->schema()->tableExists('combi_grp_tree')) {
      return;
    }

    $this->database->delete('combi_grp_tree')
      ->condition('host_type', $hostType)
      ->condition('host_id', $hostId)
      ->execute();
  }

  /**
   *
   */
  public function getAncestors(CombiGrpItemInterface $item): array {
    $this->ensureTableExists();
    $vids = $this->database->select('combi_grp_tree', 't')
      ->fields('t', ['ancestor_vid'])
      ->condition('entity_type_id', $item->getEntityTypeId())
      ->condition('descendant_vid', $item->getTreeRevisionId())
      ->condition('depth', 0, '>')
      ->orderBy('depth', 'DESC')
      ->execute()
      ->fetchCol();

    return $this->loadOrderedRevisions($item->getEntityTypeId(), array_map('intval', $vids), $item->language()->getId());
  }

  /**
   *
   */
  public function getParent(CombiGrpItemInterface $item): ?CombiGrpItemInterface {
    $parentVid = $item->getParentRevisionId();
    if ($parentVid === NULL) {
      return NULL;
    }

    $items = $this->loadOrderedRevisions($item->getEntityTypeId(), [$parentVid], $item->language()->getId());
    return $items[0] ?? NULL;
  }

  /**
   *
   */
  public function getChildren(CombiGrpItemInterface $item): array {
    $this->ensureTableExists();
    $vids = $this->database->select('combi_grp_tree', 't')
      ->fields('t', ['descendant_vid'])
      ->condition('entity_type_id', $item->getEntityTypeId())
      ->condition('ancestor_vid', $item->getTreeRevisionId())
      ->condition('depth', 1)
      ->execute()
      ->fetchCol();

    $children = $this->loadOrderedRevisions($item->getEntityTypeId(), array_map('intval', $vids), $item->language()->getId());
    usort($children, static fn(CombiGrpItemInterface $a, CombiGrpItemInterface $b): int => $a->getWeight() <=> $b->getWeight());

    return $children;
  }

  /**
   *
   */
  public function getSiblings(CombiGrpItemInterface $item, bool $includeSelf = FALSE): array {
    $this->ensureTableExists();
    $parentVid = $item->getParentRevisionId();
    $entityTypeId = $item->getEntityTypeId();

    if ($parentVid !== NULL) {
      $query = $this->database->select('combi_grp_tree', 't')
        ->fields('t', ['descendant_vid'])
        ->condition('entity_type_id', $entityTypeId)
        ->condition('ancestor_vid', $parentVid)
        ->condition('depth', 1);

      if (!$includeSelf) {
        $query->condition('descendant_vid', $item->getTreeRevisionId(), '<>');
      }

      $vids = array_map('intval', $query->execute()->fetchCol());
      $siblings = $this->loadOrderedRevisions($entityTypeId, $vids, $item->language()->getId());
    }
    else {
      $query = $this->database->select('combi_grp_tree', 't')
        ->fields('t', ['descendant_vid'])
        ->condition('entity_type_id', $entityTypeId)
        ->condition('host_type', $item->getHostType())
        ->condition('host_id', $item->getHostId())
        ->condition('host_field_name', $item->getHostFieldName())
        ->condition('depth', 0);

      $rootVids = array_map('intval', $query->execute()->fetchCol());
      $candidates = $this->loadOrderedRevisions($entityTypeId, $rootVids, $item->language()->getId());
      $siblings = array_filter(
        $candidates,
        static fn(CombiGrpItemInterface $candidate): bool => $candidate->getParentRevisionId() === NULL
          && ($includeSelf || $candidate->getTreeRevisionId() !== $item->getTreeRevisionId()),
      );
    }

    usort($siblings, static fn(CombiGrpItemInterface $a, CombiGrpItemInterface $b): int => $a->getWeight() <=> $b->getWeight());
    return array_values($siblings);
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
    $vid = $item->getTreeRevisionId();
    if ($vid === 0) {
      return [];
    }

    $query = $this->database->select('combi_grp_tree', 't')
      ->fields('t', ['descendant_vid'])
      ->condition('entity_type_id', $item->getEntityTypeId())
      ->condition('ancestor_vid', $vid)
      ->condition('depth', 0, '>')
      ->orderBy('depth', 'ASC');

    if ($maxDepth !== NULL && $maxDepth > 0) {
      $query->condition('depth', $maxDepth, '<=');
    }

    return array_map('intval', $query->execute()->fetchCol());
  }

  /**
   *
   */
  public function hasDescendants(CombiGrpItemInterface $item): bool {
    return $this->getDescendantRevisionIds($item, 1) !== [];
  }

  /**
   * @param int[] $vids
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]
   */
  private function loadOrderedRevisions(string $entityTypeId, array $vids, string $langcode): array {
    if ($vids === []) {
      return [];
    }

    $storage = $this->entityTypeManager->getStorage($entityTypeId);
    if (!$storage instanceof RevisionableStorageInterface) {
      return [];
    }

    $revisions = $storage->loadMultipleRevisions($vids);
    $ordered = [];

    foreach ($vids as $vid) {
      if (!isset($revisions[$vid])) {
        continue;
      }
      $entity = $this->entityRepository->getTranslationFromContext($revisions[$vid], $langcode);
      if ($entity instanceof CombiGrpItemInterface) {
        $ordered[] = $entity;
      }
    }

    return $ordered;
  }

}
