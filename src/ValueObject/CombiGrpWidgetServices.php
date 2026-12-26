<?php

declare(strict_types=1);

namespace Drupal\combi_grp\ValueObject;

use Drupal\combi_grp\Contract\CombiGrpIconManagerInterface;
use Drupal\combi_grp\Contract\CombiGrpNestedWidgetHandlerInterface;
use Drupal\combi_grp\Contract\CombiGrpTreeBuilderInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
final readonly class CombiGrpWidgetServices {

  public function __construct(
    public EntityTypeManagerInterface $entityTypeManager,
    public CombiGrpTreeBuilderInterface $treeBuilder,
    public CombiGrpIconManagerInterface $iconManager,
    public CombiGrpNestedWidgetHandlerInterface $widgetHandler,
  ) {}

  /**
   *
   */
  public static function fromContainer(ContainerInterface $container): self {
    return new self(
      $container->get(EntityTypeManagerInterface::class),
      $container->get(CombiGrpTreeBuilderInterface::class),
      $container->get(CombiGrpIconManagerInterface::class),
      $container->get(CombiGrpNestedWidgetHandlerInterface::class),
    );
  }

}
