<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpRollupExtractorInterface;
use Drupal\combi_grp\Plugin\Field\FieldType\CombiGrpRefItem;
use Drupal\combi_grp\ValueObject\CombiGrpRollupOptions;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\FieldItemInterface;

/**
 *
 */
final readonly class CombiGrpRollupExtractor implements CombiGrpRollupExtractorInterface {

  private const BASE_FIELDS = [
    'id',
    'uuid',
    'vid',
    'langcode',
    'type',
    'revision_created',
    'revision_user',
    'revision_log_message',
    'revision_default',
    'revision_translation_affected',
    'default_langcode',
    'status',
    'uid',
    'created',
    'changed',
    'host_type',
    'host_id',
    'host_field_name',
    'parent_id',
    'parent_vid',
    'level',
    'subgroup',
    'weight',
  ];

  /**
   *
   */
  public function extractBranchText(CombiGrpItemInterface $root, ?CombiGrpRollupOptions $options = NULL): array {
    $options ??= new CombiGrpRollupOptions();
    $items = [$root, ...$root->getDescendants($options->maxDepth)];
    $chunks = [];

    foreach ($items as $item) {
      if (!$options->includesUnpublished() && $item instanceof EntityPublishedInterface && !$item->isPublished()) {
        continue;
      }

      if ($options->includeSubgroups !== [] && !in_array($item->getSubgroup(), $options->includeSubgroups, TRUE)) {
        continue;
      }

      array_push($chunks, ...$this->extractItemFieldsText($item, $options->excludeFields));
    }

    return $chunks;
  }

  /**
   *
   */
  public function flattenBranchText(CombiGrpItemInterface $root, ?CombiGrpRollupOptions $options = NULL): string {
    $options ??= new CombiGrpRollupOptions();
    $chunks = $this->extractBranchText($root, $options);
    return implode($options->separator, $chunks);
  }

  /**
   *
   */
  public function flattenHostEntityText(FieldableEntityInterface $host, ?CombiGrpRollupOptions $options = NULL): string {
    $options ??= new CombiGrpRollupOptions();
    $chunks = [];

    foreach ($host->getFieldDefinitions() as $fieldName => $definition) {
      if (!str_starts_with($definition->getType(), 'combi_grp_ref')) {
        continue;
      }

      foreach ($host->get($fieldName) as $fieldItem) {
        if ($fieldItem instanceof CombiGrpRefItem && $fieldItem->entity instanceof CombiGrpItemInterface) {
          array_push($chunks, ...$this->extractBranchText($fieldItem->entity, $options));
        }
      }
    }

    return implode($options->separator, $chunks);
  }

  /**
   * @param string[] $excludeFields
   * @return string[]
   */
  private function extractItemFieldsText(CombiGrpItemInterface $item, array $excludeFields): array {
    $texts = [];
    foreach ($item->getFieldDefinitions() as $fieldName => $definition) {
      $name = (string) $fieldName;
      if (!$this->shouldExtractField($item, $name, $definition->getType(), $excludeFields)) {
        continue;
      }

      foreach ($item->get($name) as $fieldItem) {
        $text = $this->extractFieldItemText($fieldItem);
        if ($text !== '') {
          $texts[] = $text;
        }
      }
    }

    return $texts;
  }

  /**
   * @param string[] $excludeFields
   */
  private function shouldExtractField(
    CombiGrpItemInterface $item,
    string $fieldName,
    string $fieldType,
    array $excludeFields,
  ): bool {
    if (in_array($fieldName, self::BASE_FIELDS, TRUE) || in_array($fieldName, $excludeFields, TRUE)) {
      return FALSE;
    }
    if (str_starts_with($fieldType, 'combi_grp_ref') || !$item->hasField($fieldName)) {
      return FALSE;
    }

    return !$item->get($fieldName)->isEmpty();
  }

  /**
   *
   */
  private function extractFieldItemText(FieldItemInterface $fieldItem): string {
    $mainProp = $fieldItem::mainPropertyName();
    if ($mainProp === NULL) {
      return '';
    }

    $raw = $fieldItem->get($mainProp)->getValue();
    if (!is_scalar($raw)) {
      return '';
    }

    return trim(preg_replace('/\s+/u', ' ', strip_tags((string) $raw)) ?? '');
  }

}
