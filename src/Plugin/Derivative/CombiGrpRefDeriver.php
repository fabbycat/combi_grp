<?php

declare(strict_types=1);

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\Derivative;

use Drupal\combi_grp\Event\CombiGrpFieldDerivativesEvent;
use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 *
 */
final class CombiGrpRefDeriver extends DeriverBase implements ContainerDeriverInterface {

  public function __construct(
    private readonly EventDispatcherInterface $eventDispatcher,
  ) {}

  /**
   *
   */
  public static function create(ContainerInterface $container, $base_plugin_id): static {
    assert(is_string($base_plugin_id));
    return new static(
      $container->get(EventDispatcherInterface::class),
    );
  }

  /**
   *
   */
  public function getDerivativeDefinitions($base_plugin_definition): array {
    $event = new CombiGrpFieldDerivativesEvent($base_plugin_definition);
    $this->eventDispatcher->dispatch($event);

    // Keep the base 'combi_grp_ref' plugin ID registered (hidden from UI)
    // so Field UI's category selection step can instantiate it without PluginNotFoundException.
    $baseFallback = $base_plugin_definition;
    $baseFallback['no_ui'] = TRUE;

    $this->derivatives = ['' => $baseFallback] + $event->derivatives;
    return $this->derivatives;
  }

}
