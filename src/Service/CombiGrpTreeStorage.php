<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Install\Schema;
use Drupal\Core\Database\Connection;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
final class CombiGrpTreeStorage {

  public const TABLE = 'combi_grp_tree';

  private bool $tableVerified = FALSE;

  public function __construct(
    private readonly Connection $database,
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
      $schemaApi->createTable(self::TABLE, (new Schema())->buildSchema()[self::TABLE]);
    }

    $this->tableVerified = TRUE;
  }

  /**
   *
   */
  public function deleteByRevision(string $entityTypeId, int $revisionId): void {
    $this->ensureTableExists();
    $this->database->delete(self::TABLE)
      ->condition('entity_type', $entityTypeId)
      ->condition('descendant_vid', $revisionId)
      ->execute();
  }

  /**
   *
   */
  public function deleteRevisionBranch(string $entityTypeId, int $revisionId): void {
    $this->ensureTableExists();
    $condition = $this->database->condition('OR')
      ->condition('ancestor_vid', $revisionId)
      ->condition('descendant_vid', $revisionId);

    $this->database->delete(self::TABLE)
      ->condition('entity_type', $entityTypeId)
      ->condition($condition)
      ->execute();
  }

  /**
   *
   */
  public function deleteEntityAllRevisions(string $entityTypeId, int $entityId): void {
    $this->ensureTableExists();
    $condition = $this->database->condition('OR')
      ->condition('ancestor_id', $entityId)
      ->condition('descendant_id', $entityId);

    $this->database->delete(self::TABLE)
      ->condition('entity_type', $entityTypeId)
      ->condition($condition)
      ->execute();
  }

  /**
   *
   */
  public function insertClosureRow(
    string $entityTypeId,
    int $ancestorId,
    int $ancestorVid,
    int $descendantId,
    int $descendantVid,
    int $depth,
    int $weight,
  ): void {
    $this->ensureTableExists();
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
   * @return int[]
   */
  public function selectDescendantVids(string $entityTypeId, int $ancestorVid, ?int $exactDepth = NULL, ?int $maxDepth = NULL): array {
    $this->ensureTableExists();
    $query = $this->database->select(self::TABLE, 't')
      ->fields('t', ['descendant_vid'])
      ->condition('entity_type', $entityTypeId)
      ->condition('ancestor_vid', $ancestorVid);

    if ($exactDepth !== NULL) {
      $query->condition('depth', $exactDepth);
    }
    if ($exactDepth === NULL) {
      $query->condition('depth', 0, '>');
    }
    if ($maxDepth !== NULL && $maxDepth > 0) {
      $query->condition('depth', $maxDepth, '<=');
    }

    return array_map('intval', $query->orderBy('depth')->orderBy('weight')->execute()->fetchCol());
  }

  /**
   * @return int[]
   */
  public function selectAncestorVids(string $entityTypeId, int $descendantVid): array {
    $this->ensureTableExists();
    return array_map('intval', $this->database->select(self::TABLE, 't')
      ->fields('t', ['ancestor_vid'])
      ->condition('entity_type', $entityTypeId)
      ->condition('descendant_vid', $descendantVid)
      ->condition('depth', 0, '>')
      ->orderBy('depth', 'DESC')
      ->execute()
      ->fetchCol());
  }

  /**
   * @return array<int, array<string, mixed>>
   */
  public function selectAncestorRows(string $entityTypeId, int $descendantVid): array {
    $this->ensureTableExists();
    return $this->database->select(self::TABLE, 't')
      ->fields('t', ['ancestor_id', 'ancestor_vid', 'depth'])
      ->condition('entity_type', $entityTypeId)
      ->condition('descendant_vid', $descendantVid)
      ->condition('depth', 0, '>')
      ->execute()
      ->fetchAll();
  }

}
