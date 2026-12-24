<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\Core\Field\FieldItemInterface;
use Drupal\combi_grp\Plugin\Field\FieldType\CombiGrpRefItem;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpRollupExtractorInterface;
use Drupal\combi_grp\Contract\CombiGrpTokenResolverInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeBuilderInterface;
use Drupal\combi_grp\ValueObject\CombiGrpRollupOptions;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Utility\Token;

/**
 *
 */
final readonly class CombiGrpTokenResolver implements CombiGrpTokenResolverInterface {

  public function __construct(
    private CombiGrpRollupExtractorInterface $rollupExtractor,
    private CombiGrpTreeBuilderInterface $treeBuilder,
    private Token $tokenService,
  ) {}

  /**
   *
   */
  public function getStandardTokenDefinitions(string $targetTokenType = 'combi_grp'): array {
    return [
      'id' => ['name' => new TranslatableMarkup('Item ID'), 'description' => new TranslatableMarkup('The unique entity ID of the Combi Group item.')],
      'vid' => ['name' => new TranslatableMarkup('Revision ID'), 'description' => new TranslatableMarkup('The revision ID of the Combi Group item.')],
      'level' => ['name' => new TranslatableMarkup('Hierarchy level'), 'description' => new TranslatableMarkup('The depth level (0 = root, 1 = subgroup, etc.).')],
      'subgroup' => ['name' => new TranslatableMarkup('Subgroup machine name'), 'description' => new TranslatableMarkup('The machine name of the subgroup (or "root").')],
      'weight' => ['name' => new TranslatableMarkup('Weight'), 'description' => new TranslatableMarkup('The sort weight among sibling items.')],
      'rollup' => ['name' => new TranslatableMarkup('Rolled-up branch text'), 'description' => new TranslatableMarkup('Combined plain text across this item and all nested descendants.')],
      'parent' => ['name' => new TranslatableMarkup('Parent item'), 'description' => new TranslatableMarkup('Chainable parent item tokens.'), 'type' => $targetTokenType],
      'root' => ['name' => new TranslatableMarkup('Root item'), 'description' => new TranslatableMarkup('Chainable outermost root item tokens.'), 'type' => $targetTokenType],
      'first_child' => ['name' => new TranslatableMarkup('First child item'), 'description' => new TranslatableMarkup('Chainable tokens for the first direct child.'), 'type' => $targetTokenType],
      'last_child' => ['name' => new TranslatableMarkup('Last child item'), 'description' => new TranslatableMarkup('Chainable tokens for the last direct child.'), 'type' => $targetTokenType],
      'prev_sibling' => ['name' => new TranslatableMarkup('Previous sibling item'), 'description' => new TranslatableMarkup('Chainable tokens for the preceding sibling.'), 'type' => $targetTokenType],
      'next_sibling' => ['name' => new TranslatableMarkup('Next sibling item'), 'description' => new TranslatableMarkup('Chainable tokens for the following sibling.'), 'type' => $targetTokenType],
      'ancestors' => ['name' => new TranslatableMarkup('Ancestors'), 'description' => new TranslatableMarkup('Chainable ancestor collection tokens.'), 'dynamic' => TRUE],
      'children' => ['name' => new TranslatableMarkup('Direct children'), 'description' => new TranslatableMarkup('Chainable child collection tokens.'), 'dynamic' => TRUE],
      'siblings' => ['name' => new TranslatableMarkup('Siblings'), 'description' => new TranslatableMarkup('Chainable sibling collection tokens.'), 'dynamic' => TRUE],
      'descendants' => ['name' => new TranslatableMarkup('All descendants'), 'description' => new TranslatableMarkup('Chainable descendant collection tokens.'), 'dynamic' => TRUE],
    ];
  }

  /**
   *
   */
  public function resolveHostFieldTokens(
    FieldableEntityInterface $host,
    string $fieldName,
    array $fieldTokens,
    array $options = [],
    ?BubbleableMetadata $bubbleableMetadata = NULL,
  ): array {
    $fieldList = $host->get($fieldName);
    if ($fieldList->isEmpty()) {
      return [];
    }

    $replacements = [];
    foreach ($fieldTokens as $subChain => $original) {
      $parts = explode(':', (string) $subChain);
      if ($parts === ['rollup']) {
        $replacements[$original] = $this->rollupExtractor->flattenHostEntityText($host);
        continue;
      }

      $delta = ctype_digit($parts[0]) ? (int) array_shift($parts) : 0;
      $deltaItem = $fieldList->get($delta);
      if (!$deltaItem instanceof CombiGrpRefItem || !$deltaItem->entity instanceof CombiGrpItemInterface) {
        continue;
      }

      $chain = implode(':', $parts);
      $resolved = $chain !== ''
        ? $this->resolveChain($deltaItem->entity, $chain, $options, $bubbleableMetadata)
        : (string) $deltaItem->entity->label();

      if ($resolved !== NULL) {
        $replacements[$original] = $resolved;
      }
    }

    return $replacements;
  }

  /**
   *
   */
  public function resolveChain(
    CombiGrpItemInterface $item,
    string $chain,
    array $options = [],
    ?BubbleableMetadata $bubbleableMetadata = NULL,
  ): ?string {
    $segments = array_values(array_filter(explode(':', $chain), static fn(string $s): bool => $s !== ''));
    if ($segments === []) {
      return NULL;
    }

    $current = $item;
    $total = count($segments);

    for ($i = 0; $i < $total; $i++) {
      $bubbleableMetadata?->addCacheableDependency($current);
      $segment = $segments[$i];
      $remaining = array_slice($segments, $i + 1);

      // 1. Terminal scalar properties and rollup text.
      if ($remaining === []) {
        $scalar = $this->resolveScalarProperty($current, $segment);
        if ($scalar !== NULL) {
          return $scalar;
        }
      }

      // 2. Single-item traversal hops (can be chained arbitrarily deep).
      $nextSingle = match ($segment) {
        'parent' => $current->getParentItem(),
        'root' => $this->resolveRootAncestor($current),
        'first_child' => $current->getChildren()[0] ?? NULL,
        'last_child' => array_last($current->getChildren()),
        'prev_sibling' => $this->resolveAdjacentSibling($current, -1),
        'next_sibling' => $this->resolveAdjacentSibling($current, 1),
        default => FALSE,
      };

      if ($nextSingle !== FALSE) {
        if (!$nextSingle instanceof CombiGrpItemInterface) {
          return NULL;
        }
        $current = $nextSingle;
        continue;
      }

      // 3. Collection hops: ancestors, children, siblings, descendants.
      if (in_array($segment, ['ancestors', 'children', 'siblings', 'descendants'], TRUE)) {
        $collection = match ($segment) {
          'ancestors' => $current->getAncestors(),
          'children' => $current->getChildren(),
          'siblings' => $current->getSiblings(FALSE),
          'descendants' => $current->getDescendants(),
        };

        return $this->resolveCollectionChain($collection, $remaining, $options, $bubbleableMetadata);
      }

      // 4. Field value or entity token delegation on the current item.
      if ($current->hasField($segment)) {
        return $this->resolveFieldChain($current, $segment, $remaining, $options, $bubbleableMetadata);
      }

      // Fallback to Drupal's Token service for standard entity tokens (e.g. created, uid, uuid).
      $entityType = $current->getEntityTypeId();
      $subToken = '[' . $entityType . ':' . implode(':', [$segment, ...$remaining]) . ']';
      $replaced = $this->tokenService->replace($subToken, [$entityType => $current], $options + ['clear' => TRUE], $bubbleableMetadata);
      return $replaced !== '' ? $replaced : NULL;
    }

    return (string) $current->label();
  }

  /**
   *
   */
  private function resolveScalarProperty(CombiGrpItemInterface $item, string $property): ?string {
    return match ($property) {
      'id' => (string) $item->id(),
      'vid' => (string) $item->getTreeRevisionId(),
      'level' => (string) $item->getLevel(),
      'subgroup' => $item->getSubgroup(),
      'weight' => (string) $item->getWeight(),
      'host_type' => $item->getHostType(),
      'host_id' => $item->getHostId(),
      'host_field' => $item->getHostFieldName(),
      'rollup' => $this->rollupExtractor->flattenBranchText($item),
      default => NULL,
    };
  }

  /**
   *
   */
  private function resolveRootAncestor(CombiGrpItemInterface $item): CombiGrpItemInterface {
    $ancestors = $item->getAncestors();
    // getAncestors() is ordered outermost -> immediate parent.
    return $ancestors[0] ?? $item;
  }

  /**
   *
   */
  private function resolveAdjacentSibling(CombiGrpItemInterface $item, int $offset): ?CombiGrpItemInterface {
    $allSiblings = $item->getSiblings(TRUE);
    $currentVid = $item->getTreeRevisionId();

    foreach ($allSiblings as $index => $sibling) {
      if ($sibling->getTreeRevisionId() === $currentVid) {
        return $allSiblings[$index + $offset] ?? NULL;
      }
    }

    return NULL;
  }

  /**
   * @param \Drupal\combi_grp\Contract\CombiGrpItemInterface[] $collection
   * @param string[] $remaining
   */
  private function resolveCollectionChain(
    array $collection,
    array $remaining,
    array $options,
    ?BubbleableMetadata $bubbleableMetadata,
  ): ?string {
    foreach ($collection as $member) {
      $bubbleableMetadata?->addCacheableDependency($member);
    }

    if ($remaining === [] || $remaining[0] === 'count') {
      return (string) count($collection);
    }

    // Optional subgroup filter: e.g. children:details:0:field_body or descendants:details:rollup.
    $first = $remaining[0];
    if (!ctype_digit($first) && !in_array($first, ['first', 'last', 'rollup'], TRUE)) {
      $collection = array_values(array_filter(
        $collection,
        static fn(CombiGrpItemInterface $m): bool => $m->getSubgroup() === $first,
      ));
      array_shift($remaining);
    }

    if ($remaining === [] || $remaining[0] === 'count') {
      return (string) count($collection);
    }

    if ($remaining[0] === 'rollup') {
      $chunks = [];
      $rollupOpts = new CombiGrpRollupOptions(maxDepth: 0);
      foreach ($collection as $member) {
        array_push($chunks, ...$this->rollupExtractor->extractBranchText($member, $rollupOpts));
      }
      return implode(' ', $chunks);
    }

    $target = match ($remaining[0]) {
      'first' => $collection[0] ?? NULL,
      'last' => array_last($collection),
      default => ctype_digit($remaining[0]) ? ($collection[(int) $remaining[0]] ?? NULL) : NULL,
    };

    if (!$target instanceof CombiGrpItemInterface) {
      return NULL;
    }

    $tail = array_slice($remaining, 1);
    return $tail !== []
      ? $this->resolveChain($target, implode(':', $tail), $options, $bubbleableMetadata)
      : (string) $target->label();
  }

  /**
   * @param string[] $remaining
   */
  private function resolveFieldChain(
    CombiGrpItemInterface $item,
    string $fieldName,
    array $remaining,
    array $options,
    ?BubbleableMetadata $bubbleableMetadata,
  ): ?string {
    $fieldList = $item->get($fieldName);
    if ($fieldList->isEmpty()) {
      return NULL;
    }

    // Support delta indexing on multi-value fields (e.g. field_tags:1:entity:name).
    $delta = 0;
    if ($remaining !== [] && ctype_digit($remaining[0])) {
      $delta = (int) array_shift($remaining);
    }

    $deltaItem = $fieldList->get($delta);
    if (!$deltaItem instanceof FieldItemInterface) {
      return NULL;
    }

    if ($remaining === []) {
      $mainProp = $deltaItem::mainPropertyName();
      $value = $mainProp !== NULL ? ($deltaItem->get($mainProp)->getValue() ?? NULL) : NULL;
      if (is_string($value)) {
        return trim(strip_tags($value));
      }
      if (is_scalar($value)) {
        return (string) $value;
      }
      if (isset($deltaItem->entity) && $deltaItem->entity instanceof FieldableEntityInterface) {
        $bubbleableMetadata?->addCacheableDependency($deltaItem->entity);
        return (string) $deltaItem->entity->label();
      }
      return NULL;
    }

    // Chain into referenced entity tokens (e.g. field_image:entity:url or field_ref:title).
    if (($remaining[0] === 'entity' || isset($deltaItem->entity)) && $deltaItem->entity instanceof FieldableEntityInterface) {
      if ($remaining[0] === 'entity') {
        array_shift($remaining);
      }
      $refEntity = $deltaItem->entity;
      $bubbleableMetadata?->addCacheableDependency($refEntity);
      $refType = $refEntity->getEntityTypeId();
      $subToken = '[' . $refType . ':' . implode(':', $remaining) . ']';
      $replaced = $this->tokenService->replace($subToken, [$refType => $refEntity], $options + ['clear' => TRUE], $bubbleableMetadata);
      return $replaced !== '' ? $replaced : NULL;
    }

    $propName = $remaining[0];
    $propValue = $deltaItem->get($propName)?->getValue();
    return is_scalar($propValue) ? (string) $propValue : NULL;
  }

  /**
   *
   */
  public function resolvePrefixedTokens(
    CombiGrpItemInterface $item,
    array $prefixedTokens,
    array $options = [],
    ?BubbleableMetadata $bubbleableMetadata = NULL,
  ): array {
    $replacements = [];
    foreach ($prefixedTokens as $chain => $original) {
      $resolved = $this->resolveChain($item, (string) $chain, $options, $bubbleableMetadata);
      if ($resolved !== NULL) {
        $replacements[$original] = $resolved;
      }
    }
    return $replacements;
  }

}
