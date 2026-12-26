<?php

declare(strict_types=1);

namespace Drupal\combi_grp\ValueObject;

use Drupal\combi_grp\Contract\CombiGrpDisplayRendererInterface;
use Drupal\combi_grp\Contract\CombiGrpIconManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

final readonly class CombiGrpFormatterServices {

  public function __construct(
    public EntityTypeManagerInterface $entityTypeManager,
    public CombiGrpIconManagerInterface $iconManager,
    public CombiGrpDisplayRendererInterface $displayRenderer,
  ) {}

  public static function fromContainer(ContainerInterface $container): self {
    return new self(
      $container->get(EntityTypeManagerInterface::class),
      $container->get(CombiGrpIconManagerInterface::class),
      $container->get(CombiGrpDisplayRendererInterface::class),
    );
  }

}
