<?php declare(strict_types=1);

namespace Drupal\combi_grp_type\Security;

use Drupal\combi_grp\Contract\CombiGrpPermissionProviderInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

final readonly class CombiGrpTypePermissions implements ContainerInjectionInterface {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CombiGrpPermissionProviderInterface $permissionProvider,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(EntityTypeManagerInterface::class),
      $container->get(CombiGrpPermissionProviderInterface::class),
    );
  }

  public function permissions(): array {
    $perms = [];
    foreach ($this->entityTypeManager->getStorage('combi_grp_type')->loadMultiple() as $bundle) {
      $perms += $this->permissionProvider->buildBundlePermissions((string) $bundle->id(), (string) $bundle->label());
    }
    return $perms;
  }

}
