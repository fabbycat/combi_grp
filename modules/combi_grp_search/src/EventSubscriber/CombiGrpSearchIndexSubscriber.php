<?php

declare(strict_types=1);

namespace Drupal\combi_grp_search\EventSubscriber;

use Drupal\combi_grp\CombiGrpTreeEvents;
use Drupal\combi_grp\Event\CombiGrpItemRemovedEvent;
use Drupal\combi_grp\Event\CombiGrpItemSyncedEvent;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\search_api\Plugin\search_api\datasource\ContentEntityTrackingManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 *
 */
final readonly class CombiGrpSearchIndexSubscriber implements EventSubscriberInterface {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    #[Autowire(service: 'search_api.entity_datasource.tracking_manager')]
    private ContentEntityTrackingManager $trackingManager,
  ) {}

  /**
   *
   */
  public static function getSubscribedEvents(): array {
    return [
      CombiGrpTreeEvents::ITEM_SYNCED => 'onItemSynced',
      CombiGrpTreeEvents::ITEM_REMOVED => 'onItemRemoved',
    ];
  }

  /**
   *
   */
  public function onItemSynced(CombiGrpItemSyncedEvent $event): void {
    $coord = $event->item->getTreeCoordinate();
    $this->markHostForReindex($coord->hostType, $coord->hostId);
  }

  /**
   *
   */
  public function onItemRemoved(CombiGrpItemRemovedEvent $event): void {
    $this->markHostForReindex($event->coordinate->hostType, $event->coordinate->hostId);
  }

  /**
   *
   */
  private function markHostForReindex(string $hostType, string $hostId): void {
    if ($hostType === '' || $hostId === '' || $hostId === '0') {
      return;
    }

    if (!$this->entityTypeManager->hasDefinition($hostType)) {
      return;
    }

    $host = $this->entityTypeManager->getStorage($hostType)->load($hostId);
    if ($host !== NULL) {
      $this->trackingManager->entityUpdate($host);
    }
  }

}
