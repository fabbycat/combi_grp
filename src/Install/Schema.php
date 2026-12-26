<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Install;

use Drupal\Core\Hook\Attribute\Hook;

/**
 *
 */
final class Schema {

  /**
 *
 */
  #[Hook('schema')]
  public function buildSchema(): array {
    return [
      'combi_grp_tree' => [
        'description' => 'Closure table storing ancestor-descendant relationships for revision-scoped Combi Group trees.',
        'fields' => $this->buildTreeFields(),
        'primary key' => ['entity_type', 'ancestor_vid', 'descendant_vid'],
        'indexes' => $this->buildTreeIndexes(),
      ],
    ];
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  private function buildTreeFields(): array {
    return [
      'entity_type' => ['type' => 'varchar_ascii', 'length' => 64, 'not null' => TRUE],
      'ancestor_id' => ['type' => 'int', 'unsigned' => TRUE, 'not null' => TRUE],
      'ancestor_vid' => ['type' => 'int', 'unsigned' => TRUE, 'not null' => TRUE],
      'descendant_id' => ['type' => 'int', 'unsigned' => TRUE, 'not null' => TRUE],
      'descendant_vid' => ['type' => 'int', 'unsigned' => TRUE, 'not null' => TRUE],
      'depth' => ['type' => 'int', 'unsigned' => TRUE, 'not null' => TRUE, 'default' => 0],
      'weight' => ['type' => 'int', 'not null' => TRUE, 'default' => 0],
    ];
  }

  /**
   * @return array<string, string[]>
   */
  private function buildTreeIndexes(): array {
    return [
      'descendant_lookup' => ['entity_type', 'descendant_vid', 'depth'],
      'ancestor_depth' => ['entity_type', 'ancestor_vid', 'depth', 'weight'],
      'entity_id_lookup' => ['entity_type', 'ancestor_id', 'descendant_id'],
    ];
  }

}
