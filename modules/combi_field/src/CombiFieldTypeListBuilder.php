<?php

declare(strict_types=1);

namespace Drupal\combi_field;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Url;

/**
 * Provides a listing of Combi field configuration entities.
 *
 * Renders the administrative collection table at
 * '/admin/structure/combi_field' using Drupal's ConfigEntityListBuilder API.
 * Each row displays the CombiFieldType's human-readable label, machine name,
 * description, and a summary of its configured subfields, alongside dropbutton
 * operations for editing metadata, managing subfields, configuring form and
 * view displays, or deleting the configuration entity.
 *
 * Registered as the 'list_builder' handler in the CombiFieldType entity
 * attribute/annotation and invoked automatically by Drupal's entity list
 * controller for the 'entity.combi_field_type.collection' route.
 *
 * @see \Drupal\combi_field\Entity\CombiFieldType
 * @see \Drupal\Core\Config\Entity\ConfigEntityListBuilder
 */
final class CombiFieldTypeListBuilder extends ConfigEntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['label'] = $this->t('Label');
    $header['id'] = $this->t('Machine name');
    $header['description'] = $this->t('Description');
    $header['subfields'] = $this->t('Subfields');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\combi_field\CombiFieldTypeInterface $entity */
    $row['label'] = $entity->label();
    $row['id'] = $entity->id();
    $row['description'] = $entity->get('description') ?? '';
    $row['subfields'] = count($entity->getSubfields());
    return $row + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultOperations(EntityInterface $entity, CacheableMetadata $cacheability): array {
    $operations = parent::getDefaultOperations($entity, $cacheability);

    $access = $entity->access('update', return_as_object: TRUE);
    $cacheability->addCacheableDependency($access);

    if ($access->isAllowed()) {
      $operations['manage-fields'] = [
        'title' => $this->t('Manage fields'),
        'weight' => 11,
        'url' => Url::fromRoute('combi_field.manage_fields', [
          'combi_field_type' => $entity->id(),
        ]),
      ];
      $operations['manage-form-display'] = [
        'title' => $this->t('Manage form display'),
        'weight' => 12,
        'url' => Url::fromRoute('combi_field.manage_form_display', [
          'combi_field_type' => $entity->id(),
        ]),
      ];
      $operations['manage-display'] = [
        'title' => $this->t('Manage display'),
        'weight' => 13,
        'url' => Url::fromRoute('combi_field.manage_display', [
          'combi_field_type' => $entity->id(),
        ]),
      ];
    }

    return $operations;
  }

}
