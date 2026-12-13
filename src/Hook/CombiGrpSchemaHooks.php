<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 *
 */
final readonly class CombiGrpSchemaHooks {

  /**
 *
 */
  #[Hook('schema')]
  public function schema(): array {
    return [
      'combi_grp_tree' => [
        'description' => 'Closure table storing ancestor-descendant relationships across revisions.',
        'fields' => [
          'entity_type_id' => [
            'type' => 'varchar_ascii',
            'length' => 32,
            'not null' => TRUE,
            'description' => 'The entity type ID of the group items.',
          ],
          'ancestor_id' => [
            'type' => 'int',
            'unsigned' => TRUE,
            'not null' => TRUE,
            'description' => 'The ancestor entity ID.',
          ],
          'ancestor_vid' => [
            'type' => 'int',
            'unsigned' => TRUE,
            'not null' => TRUE,
            'description' => 'The ancestor revision ID.',
          ],
          'descendant_id' => [
            'type' => 'int',
            'unsigned' => TRUE,
            'not null' => TRUE,
            'description' => 'The descendant entity ID.',
          ],
          'descendant_vid' => [
            'type' => 'int',
            'unsigned' => TRUE,
            'not null' => TRUE,
            'description' => 'The descendant revision ID.',
          ],
          'depth' => [
            'type' => 'int',
            'unsigned' => TRUE,
            'not null' => TRUE,
            'default' => 0,
            'description' => 'Distance between ancestor and descendant (0 = self).',
          ],
          'host_type' => [
            'type' => 'varchar_ascii',
            'length' => 32,
            'not null' => TRUE,
            'description' => 'The host entity type ID where this group field is attached.',
          ],
          'host_id' => [
            'type' => 'varchar_ascii',
            'length' => 64,
            'not null' => TRUE,
            'description' => 'The host entity ID.',
          ],
          'host_field_name' => [
            'type' => 'varchar_ascii',
            'length' => 32,
            'not null' => TRUE,
            'default' => '',
            'description' => 'The field name on the host entity.',
          ],
        ],
        'primary key' => ['entity_type_id', 'ancestor_vid', 'descendant_vid'],
        'indexes' => [
          'descendant_depth' => ['entity_type_id', 'descendant_vid', 'depth'],
          'ancestor_depth' => ['entity_type_id', 'ancestor_vid', 'depth'],
          'host_lookup' => ['host_type', 'host_id', 'host_field_name'],
        ],
      ],
    ];
  }

}
