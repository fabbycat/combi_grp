<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\Core\Render\BubbleableMetadata;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
final readonly class CombiGrpTokenFieldEvaluator {

  /**
   * @param string[] $remaining
   */
  public function resolveFieldChain(
    CombiGrpItemInterface $item,
    string $fieldName,
    array $remaining,
    ?BubbleableMetadata $bubbleableMetadata = NULL,
  ): ?string {
    if (!$item->hasField($fieldName)) {
      return NULL;
    }

    $fieldList = $item->get($fieldName);
    if ($fieldList->isEmpty()) {
      return '';
    }

    $bubbleableMetadata?->addCacheableDependency($item);
    $delta = isset($remaining[0]) && ctype_digit($remaining[0]) ? (int) array_shift($remaining) : 0;
    $deltaItem = $fieldList->get($delta);

    return $deltaItem instanceof FieldItemInterface
      ? $this->extractDeltaItemValue($deltaItem, $remaining, $bubbleableMetadata)
      : NULL;
  }

  /**
   * @param \Drupal\combi_grp\Contract\CombiGrpItemInterface[] $collection
   * @param string[] $remaining
   * @param callable(\Drupal\combi_grp\Contract\CombiGrpItemInterface, string): ?string $chainResolver
   */
  public function resolveCollectionChain(
    array $collection,
    array $remaining,
    callable $chainResolver,
    ?BubbleableMetadata $bubbleableMetadata = NULL,
  ): ?string {
    if ($remaining === ['count']) {
      return (string) count($collection);
    }

    $filtered = $this->filterCollectionBySubgroup($collection, $remaining);
    if ($remaining === ['count']) {
      return (string) count($filtered);
    }

    $target = $this->selectCollectionItem($filtered, $remaining);
    if ($target !== NULL) {
      $bubbleableMetadata?->addCacheableDependency($target);
      $subChain = implode(':', $remaining);
      return $subChain !== '' ? $chainResolver($target, $subChain) : (string) $target->label();
    }

    return $this->joinCollectionLabels($filtered, $remaining, $chainResolver, $bubbleableMetadata);
  }

  /**
   * @param string[] $remaining
   */
  private function extractDeltaItemValue(
    FieldItemInterface $deltaItem,
    array $remaining,
    ?BubbleableMetadata $bubbleableMetadata,
  ): ?string {
    if ($remaining === []) {
      $mainProp = $deltaItem::mainPropertyName();
      $value = $mainProp !== NULL ? $deltaItem->get($mainProp)->getValue() : $deltaItem->getString();
      return is_scalar($value) ? (string) $value : '';
    }

    $propName = array_shift($remaining);
    if ($propName === 'entity' && isset($deltaItem->entity) && $deltaItem->entity instanceof FieldableEntityInterface) {
      $bubbleableMetadata?->addCacheableDependency($deltaItem->entity);
      $targetField = array_shift($remaining);
      return $targetField !== NULL && $deltaItem->entity->hasField($targetField)
        ? $deltaItem->entity->get($targetField)->getString()
        : (string) $deltaItem->entity->label();
    }

    $prop = $deltaItem->get($propName);
    $raw = $prop->getValue();
    return is_scalar($raw) ? (string) $raw : '';
  }

  /**
   * @param \Drupal\combi_grp\Contract\CombiGrpItemInterface[] $collection
   * @param string[] $remaining
   * @return \Drupal\combi_grp\Contract\CombiGrpItemInterface[]
   */
  private function filterCollectionBySubgroup(array $collection, array &$remaining): array {
    $first = $remaining[0] ?? '';
    if ($first === '' || ctype_digit($first) || in_array($first, ['first', 'last', 'join', 'count'], TRUE)) {
      return $collection;
    }

    array_shift($remaining);
    return array_values(array_filter(
      $collection,
      static fn(CombiGrpItemInterface $member): bool => $member->getSubgroup() === $first,
    ));
  }

  /**
   * @param \Drupal\combi_grp\Contract\CombiGrpItemInterface[] $collection
   * @param string[] $remaining
   */
  private function selectCollectionItem(array $collection, array &$remaining): ?CombiGrpItemInterface {
    if ($collection === [] || $remaining === []) {
      return NULL;
    }

    $selector = $remaining[0];
    if ($selector === 'first') {
      array_shift($remaining);
      return $collection[0];
    }
    if ($selector === 'last') {
      array_shift($remaining);
      return $collection[array_key_last($collection)];
    }
    if (ctype_digit($selector)) {
      array_shift($remaining);
      return $collection[(int) $selector] ?? NULL;
    }

    return NULL;
  }

  /**
   * @param \Drupal\combi_grp\Contract\CombiGrpItemInterface[] $collection
   * @param string[] $remaining
   * @param callable(\Drupal\combi_grp\Contract\CombiGrpItemInterface, string): ?string $chainResolver
   */
  private function joinCollectionLabels(
    array $collection,
    array $remaining,
    callable $chainResolver,
    ?BubbleableMetadata $bubbleableMetadata,
  ): ?string {
    $separator = ($remaining[0] ?? '') === 'join' ? ($remaining[1] ?? ', ') : ', ';
    $subChain = ($remaining[0] ?? '') === 'join' ? implode(':', array_slice($remaining, 2)) : implode(':', $remaining);

    $parts = [];
    foreach ($collection as $member) {
      $bubbleableMetadata?->addCacheableDependency($member);
      $text = $subChain !== '' ? $chainResolver($member, $subChain) : (string) $member->label();
      if ($text !== NULL && $text !== '') {
        $parts[] = $text;
      }
    }

    return implode($separator, $parts);
  }

}
