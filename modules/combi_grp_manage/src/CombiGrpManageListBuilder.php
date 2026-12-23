<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage;

use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 *
 */
final class CombiGrpManageListBuilder extends ConfigEntityListBuilder {

  /**
   *
   */
  public function buildHeader(): array {
    return [
      'label' => new TranslatableMarkup('Combi group'),
      'id' => new TranslatableMarkup('Machine name'),
      'levels' => new TranslatableMarkup('Defined levels'),
      'description' => new TranslatableMarkup('Description'),
    ] + parent::buildHeader();
  }

  /**
   *
   */
  // Add to imports at the top of CombiGrpManageListBuilder.php:

  /**
   * Use Drupal\Core\Cache\CacheableMetadata;.
   */
  public function getDefaultOperations(EntityInterface $entity, CacheableMetadata $cacheability): array {
    $operations = parent::getDefaultOperations($entity, $cacheability);

    // Match NodeTypeListBuilder: remove the forced ?destination= redirect on Edit
    // so tab navigation and saving work cleanly without unexpected redirects.
    if (isset($operations['edit']['query']['destination'])) {
      unset($operations['edit']['query']['destination']);
    }

    return $operations;
  }

  /**
   *
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof CombiGrpTypeInterface);

    $levelSummary = [];
    foreach ($entity->getLevels() as $def) {
      $levelSummary[] = sprintf('L%d: %s', $def->level, $def->label);
    }

    return [
      'label' => $entity->label(),
      'id' => $entity->id(),
      'levels' => implode(' → ', $levelSummary),
      'description' => $entity->getDescription(),
    ] + parent::buildRow($entity);
  }

}
