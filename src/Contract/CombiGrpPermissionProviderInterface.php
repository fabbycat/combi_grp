<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

interface CombiGrpPermissionProviderInterface {

  /**
   * Builds standard CRUD permissions for a given bundle ID and label.
   *
   * @return array<string, array<string, mixed>>
   */
  public function buildBundlePermissions(string $bundleId, string $bundleLabel): array;

}

