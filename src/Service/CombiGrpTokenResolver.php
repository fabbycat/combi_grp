<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpRollupExtractorInterface;
use Drupal\combi_grp\Contract\CombiGrpTokenResolverInterface;
use Drupal\combi_grp\Plugin\Field\FieldType\CombiGrpRefItem;
use Drupal\combi_grp\Contract\CombiGrpTreeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
final readonly class CombiGrpTokenResolver implements CombiGrpTokenResolverInterface {

  public function __construct(
    private CombiGrpRollupExtractorInterface $rollupExtractor,
    private CombiGrpTokenFieldEvaluator $fieldEvaluator,
    private CombiGrpTreeManagerInterface $treeManager,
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
  public function resolvePrefixedTokens(
    CombiGrpItemInterface $item,
    array $tokens,
    array $options = [],
    ?BubbleableMetadata $bubbleableMetadata = NULL,
  ): array {
    $replacements = [];
    foreach ($tokens as $chain => $original) {
      $resolved = $this->resolveChain($item, (string) $chain, $options, $bubbleableMetadata);
      if ($resolved !== NULL) {
        $replacements[$original] = $resolved;
      }
    }
    return $replacements;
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
    $segments = array_values(array_filter(explode(':', $chain), static fn(string $segment): bool => $segment !== ''));
    if ($segments === []) {
      return NULL;
    }

    $bubbleableMetadata?->addCacheableDependency($item);
    $head = array_shift($segments);

    $scalar = $this->resolveScalarToken($item, $head, $segments);
    if ($scalar !== NULL) {
      return $scalar;
    }

    $navigated = $this->resolveSingleHop($item, $head);
    if ($navigated !== NULL) {
      return $segments !== []
        ? $this->resolveChain($navigated, implode(':', $segments), $options, $bubbleableMetadata)
        : (string) $navigated->label();
    }

    $collection = $this->resolveCollection($item, $head);
    if ($collection !== NULL) {
      $resolver = fn(CombiGrpItemInterface $target, string $sub): ?string => $this->resolveChain($target, $sub, $options, $bubbleableMetadata);
      return $this->fieldEvaluator->resolveCollectionChain($collection, $segments, $resolver, $bubbleableMetadata);
    }

    return $this->fieldEvaluator->resolveFieldChain($item, $head, $segments, $bubbleableMetadata);
  }

  /**
   * @param string[] $segments
   */
  private function resolveScalarToken(CombiGrpItemInterface $item, string $head, array $segments): ?string {
    if ($segments !== []) {
      return NULL;
    }

    return match ($head) {
      'id' => (string) $item->id(),
      'vid' => (string) ($item->getTreeRevisionId() ?? ''),
      'level' => (string) $item->getLevel(),
      'subgroup' => $item->getSubgroup(),
      'weight' => (string) $item->getWeight(),
      'label' => (string) $item->label(),
      'rollup' => $this->rollupExtractor->flattenBranchText($item),
      default => NULL,
    };
  }

  /**
   *
   */
  private function resolveSingleHop(CombiGrpItemInterface $item, string $hop): ?CombiGrpItemInterface {
    return match ($hop) {
      'parent' => $item->getParentItem(),
      'root' => $this->treeManager->getRoot($item),
      'first_child' => $item->getChildren()[0] ?? NULL,
      'last_child' => ($children = $item->getChildren()) !== [] ? $children[array_key_last($children)] : NULL,
      'prev_sibling' => $this->resolveAdjacentSibling($item, -1),
      'next_sibling' => $this->resolveAdjacentSibling($item, 1),
      default => NULL,
    };
  }

  /**
   *
   */
  private function resolveAdjacentSibling(CombiGrpItemInterface $item, int $offset): ?CombiGrpItemInterface {
    $all = $item->getAllSiblings();
    foreach ($all as $index => $candidate) {
      if ($candidate->id() === $item->id()) {
        return $all[$index + $offset] ?? NULL;
      }
    }
    return NULL;
  }

  /**
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]|null
   */
  private function resolveCollection(CombiGrpItemInterface $item, string $name): ?array {
    return match ($name) {
      'ancestors' => $item->getAncestors(),
      'children' => $item->getChildren(),
      'siblings' => $item->getSiblings(),
      'descendants' => $item->getDescendants(),
      default => NULL,
    };
  }

}
