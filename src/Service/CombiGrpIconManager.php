<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\combi_grp\Contract\CombiGrpIconManagerInterface;
use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Image\ImageFactory;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\file\FileInterface;
use Drupal\media\MediaInterface;
use Drupal\media\MediaTypeInterface;

/**
 *
 */
final readonly class CombiGrpIconManager implements CombiGrpIconManagerInterface {

  public function __construct(
    private CombiGrpSettingsInterface $settings,
    private ModuleHandlerInterface $moduleHandler,
    private EntityTypeManagerInterface $entityTypeManager,
    private FileSystemInterface $fileSystem,
    private FileUrlGeneratorInterface $fileUrlGenerator,
    private ImageFactory $imageFactory,
  ) {}

  /**
   *
   */
  public function isAvailable(): bool {
    return $this->settings->areIconsEnabled() && $this->moduleHandler->moduleExists('media');
  }

  /**
   *
   */
  public function getAllowedImageMediaBundles(): array {
    if (!$this->isAvailable()) {
      return [];
    }

    $imageBundles = [];
    /** @var \Drupal\media\MediaTypeInterface[] $mediaTypes */
    $mediaTypes = $this->entityTypeManager->getStorage('media_type')->loadMultiple();
    foreach ($mediaTypes as $mediaType) {
      if ($mediaType->getSource()->getPluginId() === 'image') {
        $imageBundles[] = (string) $mediaType->id();
      }
    }

    return $imageBundles;
  }

  /**
   *
   */
  public function resolveIconUrl(?int $mediaId): ?string {
    if (!$this->isAvailable() || $mediaId === NULL || $mediaId <= 0) {
      return NULL;
    }

    $media = $this->entityTypeManager->getStorage('media')->load($mediaId);
    if (!$media instanceof MediaInterface) {
      return NULL;
    }

    $mediaType = $media->bundle->entity;
    if (!$mediaType instanceof MediaTypeInterface || $mediaType->getSource()->getPluginId() !== 'image') {
      return NULL;
    }

    $sourceField = $mediaType->getSource()->getConfiguration()['source_field'] ?? NULL;
    if (!is_string($sourceField) || !$media->hasField($sourceField) || $media->get($sourceField)->isEmpty()) {
      return NULL;
    }

    $file = $media->get($sourceField)->entity;
    if (!$file instanceof FileInterface) {
      return NULL;
    }

    return $this->fileUrlGenerator->generateString($file->getFileUri());
  }

  /**
   *
   */
  public function buildIconRenderArray(?int $mediaId, string $alt = '', int $size = 24): array {
    $url = $this->resolveIconUrl($mediaId);
    if ($url !== NULL) {
      return [
        '#type' => 'html_tag',
        '#tag' => 'img',
        '#attributes' => [
          'src' => $url,
          'alt' => $alt,
          'width' => $size,
          'height' => $size,
          'class' => ['combi-grp-bundle-icon'],
        ],
      ];
    }

    return [
      '#type' => 'icon',
      '#pack_id' => 'combi_grp',
      '#icon_id' => 'combi-group',
      '#settings' => [
        'size' => $size,
      ],
    ];
  }

  /**
   *
   */

  /**
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   */
  public function validateAndNormalizeIconFile(FileInterface $file, string $bundleMachineName): array {

    $uri = $file->getFileUri();
    if (!is_string($uri) || $uri === '') {
      return [new TranslatableMarkup('The selected Media item has no valid file URI.')];
    }

    $extension = strtolower(pathinfo($uri, PATHINFO_EXTENSION));
    $errors = $this->validateIconExtensionAndDimensions($uri, $extension);
    if ($errors !== []) {
      return $errors;
    }

    return $this->relocateNormalizedIconFile($file, $uri, $extension, $bundleMachineName);
  }

  /**
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   */
  private function validateIconExtensionAndDimensions(string $uri, string $extension): array {
    $allowed = $this->settings->getAllowedIconExtensions();
    if ($allowed !== [] && !in_array($extension, $allowed, TRUE)) {
      return [new TranslatableMarkup('The icon format ".@ext" is not allowed. Permitted formats: @list.', [
        '@ext' => $extension,
        '@list' => implode(', ', $allowed),
      ])];
    }

    if ($extension === 'svg') {
      return [];
    }

    $image = $this->imageFactory->get($uri);
    if (!$image->isValid()) {
      return [new TranslatableMarkup('The selected file is not a valid image.')];
    }

    return $this->checkDimensionBounds((int) $image->getWidth(), (int) $image->getHeight());
  }

  /**
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   */
  private function checkDimensionBounds(int $width, int $height): array {
    $maxWidth = $this->settings->getIconMaxWidth();
    $maxHeight = $this->settings->getIconMaxHeight();

    if (($maxWidth > 0 && $width > $maxWidth) || ($maxHeight > 0 && $height > $maxHeight)) {
      return [new TranslatableMarkup('Icon dimensions (@w×@h px) exceed the configured maximum (@mw×@mh px).', [
        '@w' => $width,
        '@h' => $height,
        '@mw' => $maxWidth,
        '@mh' => $maxHeight,
      ])];
    }

    return [];
  }

  /**
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   */
  private function relocateNormalizedIconFile(
    FileInterface $file,
    string $uri,
    string $extension,
    string $bundleMachineName,
  ): array {
    $directory = rtrim($this->settings->getIconUploadDirectory(), '/');
    if (!$this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
      return [new TranslatableMarkup('Unable to prepare the icon upload directory %dir.', ['%dir' => $directory])];
    }

    $targetFilename = $this->settings->getIconFilenamePrefix()
      . $bundleMachineName
      . $this->settings->getIconFilenameSuffix()
      . '.' . $extension;
    $destination = $directory . '/' . $targetFilename;

    if ($uri !== $destination) {
      $movedUri = $this->fileSystem->move($uri, $destination, FileExists::Replace);
      $file->setFileUri($movedUri);
      $file->setFilename($targetFilename);
      $file->save();
    }

    return [];
  }

}
