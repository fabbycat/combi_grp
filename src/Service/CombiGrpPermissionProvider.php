<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpPermissionProviderInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 *
 */
final readonly class CombiGrpPermissionProvider implements CombiGrpPermissionProviderInterface {

  /**
   *
   */
  public function buildBundlePermissions(string $bundleId, string $bundleLabel): array {
    $params = ['%type' => $bundleLabel];

    return [
      "view $bundleId combi grp" => [
        'title' => new TranslatableMarkup('%type: View combi group items', $params),
      ],
      "create $bundleId combi grp" => [
        'title' => new TranslatableMarkup('%type: Create new combi group items', $params),
      ],
      "edit own $bundleId combi grp" => [
        'title' => new TranslatableMarkup('%type: Edit own combi group items', $params),
      ],
      "edit any $bundleId combi grp" => [
        'title' => new TranslatableMarkup('%type: Edit any combi group items', $params),
      ],
      "delete own $bundleId combi grp" => [
        'title' => new TranslatableMarkup('%type: Delete own combi group items', $params),
      ],
      "delete any $bundleId combi grp" => [
        'title' => new TranslatableMarkup('%type: Delete any combi group items', $params),
      ],
    ];
  }

}
