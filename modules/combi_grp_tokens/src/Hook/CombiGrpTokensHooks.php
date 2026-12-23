<?php

declare(strict_types=1);

namespace Drupal\combi_grp_tokens\Hook;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpRollupExtractorInterface;
use Drupal\combi_grp\Contract\CombiGrpTokenResolverInterface;
use Drupal\combi_grp\Plugin\Field\FieldType\CombiGrpRefItem;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Utility\Token;
use Drupal\token\TokenEntityMapperInterface;

/**
 *
 */
final readonly class CombiGrpTokensHooks {

  public function __construct(
    private CombiGrpTokenResolverInterface $tokenResolver,
    private CombiGrpRollupExtractorInterface $rollupExtractor,
    private Token $tokenService,
    private TokenEntityMapperInterface $tokenEntityMapper,
    private EntityFieldManagerInterface $entityFieldManager,
  ) {}

  /**
 *
 */
  #[Hook('token_info')]
  public function tokenInfo(): array {
    $type = [
      'name' => new TranslatableMarkup('Combi Group'),
      'description' => new TranslatableMarkup('Tokens for hierarchical Combi Group items and nested subgroups.'),
      'needs-data' => 'combi_grp',
    ];

    $tokens = [
      'id' => [
        'name' => new TranslatableMarkup('Item ID'),
        'description' => new TranslatableMarkup('The unique entity ID of the Combi Group item.'),
      ],
      'vid' => [
        'name' => new TranslatableMarkup('Revision ID'),
        'description' => new TranslatableMarkup('The revision ID of the Combi Group item.'),
      ],
      'level' => [
        'name' => new TranslatableMarkup('Hierarchy level'),
        'description' => new TranslatableMarkup('The depth level (0 = root, 1 = subgroup, etc.).'),
      ],
      'subgroup' => [
        'name' => new TranslatableMarkup('Subgroup machine name'),
        'description' => new TranslatableMarkup('The machine name of the subgroup (or "root").'),
      ],
      'weight' => [
        'name' => new TranslatableMarkup('Weight'),
        'description' => new TranslatableMarkup('The sort weight among sibling items.'),
      ],
      'rollup' => [
        'name' => new TranslatableMarkup('Rolled-up branch text'),
        'description' => new TranslatableMarkup('Combined plain text across this item and all of its nested descendants.'),
      ],
      'parent' => [
        'name' => new TranslatableMarkup('Parent item'),
        'description' => new TranslatableMarkup('Chainable parent item tokens (e.g. <code>[combi_grp:parent:field_title]</code>).'),
        'type' => 'combi_grp',
      ],
      'root' => [
        'name' => new TranslatableMarkup('Root item'),
        'description' => new TranslatableMarkup('Chainable outermost root item tokens (e.g. <code>[combi_grp:root:field_title]</code>).'),
        'type' => 'combi_grp',
      ],
      'first_child' => [
        'name' => new TranslatableMarkup('First child item'),
        'description' => new TranslatableMarkup('Chainable tokens for the first direct child subgroup item.'),
        'type' => 'combi_grp',
      ],
      'last_child' => [
        'name' => new TranslatableMarkup('Last child item'),
        'description' => new TranslatableMarkup('Chainable tokens for the last direct child subgroup item.'),
        'type' => 'combi_grp',
      ],
      'prev_sibling' => [
        'name' => new TranslatableMarkup('Previous sibling item'),
        'description' => new TranslatableMarkup('Chainable tokens for the preceding sibling item.'),
        'type' => 'combi_grp',
      ],
      'next_sibling' => [
        'name' => new TranslatableMarkup('Next sibling item'),
        'description' => new TranslatableMarkup('Chainable tokens for the following sibling item.'),
        'type' => 'combi_grp',
      ],
      'ancestors' => [
        'name' => new TranslatableMarkup('Ancestors'),
        'description' => new TranslatableMarkup('Chainable ancestor collection tokens (e.g. <code>[combi_grp:ancestors:count]</code> or <code>[combi_grp:ancestors:0:field_title]</code>).'),
        'dynamic' => TRUE,
      ],
      'children' => [
        'name' => new TranslatableMarkup('Direct children'),
        'description' => new TranslatableMarkup('Chainable child collection tokens (e.g. <code>[combi_grp:children:count]</code>, <code>[combi_grp:children:0:field_body]</code>, or <code>[combi_grp:children:details:0:field_body]</code>).'),
        'dynamic' => TRUE,
      ],
      'siblings' => [
        'name' => new TranslatableMarkup('Siblings'),
        'description' => new TranslatableMarkup('Chainable sibling collection tokens (e.g. <code>[combi_grp:siblings:count]</code> or <code>[combi_grp:siblings:0:subgroup]</code>).'),
        'dynamic' => TRUE,
      ],
      'descendants' => [
        'name' => new TranslatableMarkup('All descendants'),
        'description' => new TranslatableMarkup('Chainable descendant collection tokens (e.g. <code>[combi_grp:descendants:count]</code> or <code>[combi_grp:descendants:details:rollup]</code>).'),
        'dynamic' => TRUE,
      ],
    ];

    return [
      'types' => ['combi_grp' => $type],
      'tokens' => ['combi_grp' => $tokens],
    ];
  }

  /**
 *
 */
  #[Hook('token_info_alter')]
  public function tokenInfoAlter(array &$info): void {
    // Register every combi_grp_ref field across all host entity types as an expandable
    // 'combi_grp' token tree inside drupal/token's Token Browser UI.
    $fieldMap = $this->entityFieldManager->getFieldMap();

    foreach ($fieldMap as $entityTypeId => $fields) {
      $tokenType = $this->tokenEntityMapper->getTokenTypeForEntityType($entityTypeId);
      if (!$tokenType || !isset($info['tokens'][$tokenType])) {
        continue;
      }

      foreach ($fields as $fieldName => $fieldInfo) {
        $type = (string) ($fieldInfo['type'] ?? '');
        if (!str_starts_with($type, 'combi_grp_ref')) {
          continue;
        }

        if (isset($info['tokens'][$tokenType][$fieldName])) {
          $info['tokens'][$tokenType][$fieldName]['type'] = 'combi_grp';
          $info['tokens'][$tokenType][$fieldName]['module'] = 'combi_grp_tokens';
        }
      }
    }
  }

  /**
 *
 */
  #[Hook('tokens')]
  public function tokens(string $type, array $tokens, array $data, array $options, BubbleableMetadata $bubbleableMetadata): array {
    $replacements = [];

    // 1. Direct [combi_grp:*] tokens.
    if ($type === 'combi_grp' && isset($data['combi_grp']) && $data['combi_grp'] instanceof CombiGrpItemInterface) {
      return $this->tokenResolver->resolvePrefixedTokens($data['combi_grp'], $tokens, $options, $bubbleableMetadata);
    }

    // 2. Host entity field chaining via drupal/token's TokenEntityMapper.
    $entityTypeId = $this->tokenEntityMapper->getEntityTypeForTokenType($type);
    $host = $entityTypeId ? ($data[$entityTypeId] ?? $data[$type] ?? NULL) : ($data[$type] ?? NULL);

    if (!$host instanceof FieldableEntityInterface) {
      return $replacements;
    }

    foreach ($host->getFieldDefinitions() as $fieldName => $definition) {
      if (!str_starts_with($definition->getType(), 'combi_grp_ref')) {
        continue;
      }

      $fieldTokens = $this->tokenService->findWithPrefix($tokens, $fieldName);
      if ($fieldTokens === []) {
        continue;
      }

      $fieldList = $host->get($fieldName);
      if ($fieldList->isEmpty()) {
        continue;
      }

      foreach ($fieldTokens as $subChain => $original) {
        $parts = explode(':', (string) $subChain);

        // [node:field_group:rollup] aggregates all deltas of the field on the host.
        if ($parts === ['rollup']) {
          $replacements[$original] = $this->rollupExtractor->flattenHostEntityText($host);
          continue;
        }

        // Optional delta index (e.g. [node:field_group:1:children:0:field_body]), defaulting to delta 0.
        $delta = 0;
        if (ctype_digit($parts[0])) {
          $delta = (int) array_shift($parts);
        }

        $deltaItem = $fieldList->get($delta);
        if ($deltaItem instanceof CombiGrpRefItem && $deltaItem->entity instanceof CombiGrpItemInterface) {
          $chain = implode(':', $parts);
          $resolved = $chain !== ''
            ? $this->tokenResolver->resolveChain($deltaItem->entity, $chain, $options, $bubbleableMetadata)
            : (string) $deltaItem->entity->label();

          if ($resolved !== NULL) {
            $replacements[$original] = $resolved;
          }
        }
      }
    }

    return $replacements;
  }

}
