<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\EventSubscriber;

use Drupal\combi_grp\Contract\CombiGrpIconManagerInterface;
use Drupal\combi_grp\Event\CombiGrpFieldDerivativesEvent;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final readonly class CombiGrpTypeFieldDerivativesSubscriber implements EventSubscriberInterface {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CombiGrpIconManagerInterface $iconManager,
  ) {}

  public static function getSubscribedEvents(): array {
    return [
      CombiGrpFieldDerivativesEvent::class => 'onCollectDerivatives',
    ];
  }

  public function onCollectDerivatives(CombiGrpFieldDerivativesEvent $event): void {
    $bundles = $this->entityTypeManager->getStorage('combi_grp_type')->loadMultiple();

    foreach ($bundles as $bundleId => $bundle) {
      if (!$bundle instanceof CombiGrpTypeInterface) {
        continue;
      }

      $derivative = $event->basePluginDefinition;
      $derivative['label'] = $bundle->label();
      $derivative['description'] = $bundle->getDescription() !== ''
        ? $bundle->getDescription()
        : new TranslatableMarkup('Attach a @label nested field group.', ['@label' => $bundle->label()]);
      $derivative['category'] = 'combi_grp';
      $derivative['no_ui'] = FALSE;

      $iconUrl = $this->iconManager->resolveIconUrl($bundle->getIconMediaId());
      if ($iconUrl !== NULL) {
        $derivative['combi_grp_icon_url'] = $iconUrl;
      }

      $event->derivatives[$bundleId] = $derivative;
    }
  }

}
