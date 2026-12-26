<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Plugin\Derivative;

use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
final class CombiGrpTypeFieldDeriver extends DeriverBase implements ContainerDeriverInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   *
   */
  public static function create(ContainerInterface $container, $base_plugin_id): static {
    assert(is_string($base_plugin_id));
    return new static(
    $container->get(EntityTypeManagerInterface::class),
    );
  }

  /**
   *
   */
  public function getDerivativeDefinitions($base_plugin_definition): array {
    $this->derivatives = [];
    $bundles = $this->entityTypeManager->getStorage('combi_grp_type')->loadMultiple();

    foreach ($bundles as $bundleId => $bundle) {
      if (!$bundle instanceof CombiGrpTypeInterface) {
        continue;
      }

      $this->derivatives[$bundleId] = $base_plugin_definition;
      $this->derivatives[$bundleId]['label'] = $bundle->label();
      $this->derivatives[$bundleId]['description'] = $bundle->getDescription() !== ''
        ? $bundle->getDescription()
        : new TranslatableMarkup('Attach a @label nested field group.', ['@label' => $bundle->label()]);
      $this->derivatives[$bundleId]['category'] = 'combi_grp';
      $this->derivatives[$bundleId]['no_ui'] = FALSE;
    }

    return $this->derivatives;
  }

}
