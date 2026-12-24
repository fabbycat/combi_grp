<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Entity\FieldableEntityInterface;

/**
 *
 */
interface CombiGrpTokenResolverInterface {

  /**
   * Resolves a chained token expression starting from a CombiGrpItemInterface.
   *
   * Supported chain segments:
   * - Scalar properties: id, vid, level, subgroup, weight, host_type, host_id, rollup
   * - Single-hop navigation: parent, root, first_child, last_child, next_sibling, prev_sibling
   * - Indexed/filtered collections: ancestors:{index}, children:{index}, children:{subgroup}:{index},
   *   siblings:{index}, descendants:{index}, descendants:{subgroup}:{index}
   * - Collection aggregates: children:count, descendants:count, siblings:count, ancestors:count
   * - Entity fields: any field machine name (e.g. field_title, field_body)
   */
  public function resolveChain(
    CombiGrpItemInterface $item,
    string $chain,
    array $options = [],
    ?BubbleableMetadata $bubbleableMetadata = NULL,
  ): ?string;

  /**
   * Resolves a map of sub-tokens ([prefix => original_token]) against a single item.
   *
   * @param array<string, string> $prefixedTokens
   *
   * @return array<string, string>
   */
  public function resolvePrefixedTokens(
    CombiGrpItemInterface $item,
    array $prefixedTokens,
    array $options = [],
    ?BubbleableMetadata $bubbleableMetadata = NULL,
  ): array;

  /**
   * Returns standard token definitions for any CombiGrpItemInterface token type.
   *
   * @return array<string, array<string, mixed>>
   */
  public function getStandardTokenDefinitions(string $targetTokenType = 'combi_grp'): array;

  /**
   * Resolves all prefixed tokens for a single host entity field (e.g. field_my_group:*).
   *
   * @param array<string, string> $fieldTokens
   *
   * @return array<string, string>
   */
  public function resolveHostFieldTokens(
    FieldableEntityInterface $host,
    string $fieldName,
    array $fieldTokens,
    array $options = [],
    ?BubbleableMetadata $bubbleableMetadata = NULL,
  ): array;

}
