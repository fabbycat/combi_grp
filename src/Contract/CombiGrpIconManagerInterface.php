<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

use Drupal\file\FileInterface;

/**
 *
 */
interface CombiGrpIconManagerInterface {

  /**
   * Checks whether icons are enabled and the Media module is installed.
   */
  public function isAvailable(): bool;

  /**
   * Resolves a Media entity ID into a public/relative icon URL, or NULL if invalid.
   */
  public function resolveIconUrl(?int $mediaId): ?string;

  /**
   * Builds a render array for a bundle's Media icon, falling back to the
   * default Drupal Icon API render element ('combi_grp:combi-group').
   *
   * @return array<string, mixed>
   */
  public function buildIconRenderArray(?int $mediaId, string $alt = '', int $size = 24): array;

  /**
   * Validates and normalizes an uploaded icon File entity against global icon settings
   * (storage path, prefix, suffix, allowed extensions, and max dimensions).
   *
   * @return string[]
   *   List of validation error messages (empty array if valid).
   */
  public function validateAndNormalizeIconFile(FileInterface $file, string $bundleMachineName): array;

  /**
   * Returns all Media type IDs whose source plugin is an Image media source.
   *
   * @return string[]
   */
  public function getAllowedImageMediaBundles(): array;

}
