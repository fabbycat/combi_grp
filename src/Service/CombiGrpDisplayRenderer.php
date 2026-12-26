<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpDisplayRendererInterface;
use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Field\FieldItemListInterface;

final readonly class CombiGrpDisplayRenderer implements CombiGrpDisplayRendererInterface {

  public function __construct(
    private EntityDisplayRepositoryInterface $displayRepository,
  ) {}

  public function renderActiveFields(
    CombiGrpItemInterface $item,
    array $activeFieldNames,
    string $langcode,
    string $viewMode = 'default',
  ): array {
    $viewDisplay = $this->displayRepository->getViewDisplay($item->getEntityTypeId(), $item->bundle(), $viewMode);
    $rendered = [];

    foreach ($activeFieldNames as $fieldName) {
      if (!$item->hasField($fieldName)) {
        continue;
      }

      $fieldList = $item->get($fieldName);
      if ($fieldList instanceof FieldItemListInterface && !$fieldList->isEmpty()) {
        $rendered[$fieldName] = $viewDisplay->build($item)[$fieldName] ?? $fieldList->view(['label' => 'above', 'langcode' => $langcode]);
      }
    }

    return $rendered;
  }

}
