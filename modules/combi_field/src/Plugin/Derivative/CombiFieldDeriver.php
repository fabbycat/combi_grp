<?php

declare(strict_types=1);

namespace Drupal\combi_field\Plugin\Derivative;

use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides field type plugin derivatives for each CombiFieldType entity.
 */
final class CombiFieldDeriver extends DeriverBase implements ContainerDeriverInterface {

  /**
   * Constructs a CombiFieldDeriver object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, $base_plugin_id): static {
    return new static(
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getDerivativeDefinitions($base_plugin_definition): array {
    $this->derivatives = [];

    if (!$this->entityTypeManager->hasDefinition('combi_field_type')) {
      return $this->derivatives;
    }

    $combiTypes = $this->entityTypeManager->getStorage('combi_field_type')->loadMultiple();
    foreach ($combiTypes as $id => $combiType) {
      /** @var \Drupal\combi_field\CombiFieldTypeInterface $combiType */
      $this->derivatives[$id] = [
        'id' => 'combi_field:' . $id,
        'label' => $combiType->label(),
        'description' => $combiType->get('description') ?: $base_plugin_definition['description'],
        'category' => 'combi_field',
      ] + $base_plugin_definition;
    }

    return $this->derivatives;
  }

}
