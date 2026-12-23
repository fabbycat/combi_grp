<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Service;

use Drupal\media\Plugin\media\source\Image;
use Drupal\media\MediaTypeInterface;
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
    foreach ($this->entityTypeManager->getStorage('media_type')->loadMultiple() as $mediaType) {
      if ($mediaType instanceof MediaTypeInterface && $mediaType->getSource() instanceof Image) {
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
    if (!$media instanceof MediaInterface || !$media->getSource() instanceof Image) {
      return NULL;
    }

    $sourceField = $media->getSource()->getConfiguration()['source_field'] ?? NULL;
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
  public function validateAndNormalizeIconFile(FileInterface $file, string $bundleMachineName): array {
    $errors = [];
    $uri = $file->getFileUri();
    $extension = strtolower(pathinfo($uri, PATHINFO_EXTENSION));

    $allowedExtensions = $this->settings->getAllowedIconExtensions();
    if ($allowedExtensions !== [] && !in_array($extension, $allowedExtensions, TRUE)) {
      $errors[] = (string) new TranslatableMarkup('Icon file extension .@ext is not allowed. Allowed types: @types.', [
        '@ext' => $extension,
        '@types' => implode(', ', $allowedExtensions),
      ]);
      return $errors;
    }

    if ($extension !== 'svg') {
      $maxWidth = $this->settings->getIconMaxWidth();
      $maxHeight = $this->settings->getIconMaxHeight();
      $image = $this->imageFactory->get($uri);

      if ($image->isValid()) {
        if ($maxWidth > 0 && $image->getWidth() > $maxWidth) {
          $errors[] = (string) new TranslatableMarkup('Icon width (@w px) exceeds the maximum allowed @max px.', [
            '@w' => $image->getWidth(),
            '@max' => $maxWidth,
          ]);
        }
        if ($maxHeight > 0 && $image->getHeight() > $maxHeight) {
          $errors[] = (string) new TranslatableMarkup('Icon height (@h px) exceeds the maximum allowed @max px.', [
            '@h' => $image->getHeight(),
            '@max' => $maxHeight,
          ]);
        }
      }
    }

    if ($errors !== []) {
      return $errors;
    }

    $directory = rtrim($this->settings->getIconUploadDirectory(), '/');
    $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);

    $prefix = $this->settings->getIconFilenamePrefix();
    $suffix = $this->settings->getIconFilenameSuffix();
    $targetFilename = $prefix . $bundleMachineName . $suffix . '.' . $extension;
    $targetUri = $directory . '/' . $targetFilename;

    if ($uri !== $targetUri) {
      $movedUri = $this->fileSystem->move($uri, $targetUri, FileExists::Replace);
      if (is_string($movedUri)) {
        $file->setFileUri($movedUri);
        $file->setFilename($targetFilename);
        $file->save();
      }
    }

    return [];
  }

}
