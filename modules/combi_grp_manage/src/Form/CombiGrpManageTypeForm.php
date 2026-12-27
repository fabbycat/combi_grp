<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Form;

use Drupal\combi_grp\Contract\CombiGrpIconManagerInterface;
use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\combi_grp_type\Contract\CombiGrpTypeInterface;
use Drupal\Core\Entity\BundleEntityFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\media\MediaInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
final class CombiGrpManageTypeForm extends BundleEntityFormBase {

  protected CombiGrpIconManagerInterface $iconManager;

  protected CombiGrpSettingsInterface $settings;

  public function __construct(
    CombiGrpIconManagerInterface $iconManager,
    CombiGrpSettingsInterface $settings,
  ) {
    $this->iconManager = $iconManager;
    $this->settings = $settings;
  }

  /**
   *
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(CombiGrpIconManagerInterface::class),
      $container->get(CombiGrpSettingsInterface::class),
    );
  }

  /**
   *
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeInterface $bundle */
    $bundle = $this->entity;

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => new TranslatableMarkup('Label'),
      '#maxlength' => 255,
      '#default_value' => $bundle->label(),
      '#required' => TRUE,
    ];

    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $bundle->id(),
      '#maxlength' => 32,
      '#machine_name' => [
        'exists' => ['\Drupal\combi_grp_type\Entity\CombiGrpType', 'load'],
      ],
      '#disabled' => !$bundle->isNew(),
    ];

    $form['description'] = [
      '#type' => 'textarea',
      '#title' => new TranslatableMarkup('Description'),
      '#default_value' => $bundle->getDescription(),
      '#rows' => 2,
    ];

    if ($this->iconManager->isAvailable()) {
      $form['icon_wrapper'] = $this->buildIconWrapperElement($bundle);
    }

    return $this->protectBundleIdElement($form);
  }

  /**
   *
   */
  protected function actions(array $form, FormStateInterface $form_state): array {
    $actions = parent::actions($form, $form_state);

    if ($this->moduleHandler->moduleExists('field_ui') && $this->entity->isNew()) {
      $actions['save_continue'] = $actions['submit'];
      $actions['save_continue']['#value'] = new TranslatableMarkup('Save and manage fields');
      $actions['save_continue']['#redirect'] = TRUE;
    }

    return $actions;
  }

  /**
   *
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    if (!$this->iconManager->isAvailable()) {
      return;
    }

    $mediaId = $form_state->getValue('icon_media');
    if (is_numeric($mediaId) && (int) $mediaId > 0) {
      $this->validateSelectedIconMedia((int) $mediaId, $form_state);
    }
  }

  /**
   *
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\combi_grp_type\Contract\CombiGrpTypeInterface $bundle */
    $bundle = $this->entity;

    if ($this->iconManager->isAvailable()) {
      $mediaId = $form_state->getValue('icon_media');
      $bundle->setIconMediaId(is_numeric($mediaId) ? (int) $mediaId : NULL);
    }

    $status = parent::save($form, $form_state);
    $this->messenger()->addStatus(new TranslatableMarkup('Saved combi group %label.', [
      '%label' => $bundle->label(),
    ]));

    $trigger = $form_state->getTriggeringElement();
    $redirectUrl = !empty($trigger['#redirect'])
      ? new Url('entity.combi_grp.field_ui_fields', ['combi_grp_type' => $bundle->id()])
      : $bundle->toUrl('collection');
    $form_state->setRedirectUrl($redirectUrl);

    return $status;
  }

  /**
   *
   */
  private function buildIconWrapperElement(CombiGrpTypeInterface $bundle): array {
    $currentMediaId = $bundle->getIconMediaId();
    $currentMedia = $currentMediaId !== NULL
      ? $this->entityTypeManager->getStorage('media')->load($currentMediaId)
      : NULL;

    $allowedMediaBundles = $this->settings->getIconMediaBundles();
    $selectionSettings = $allowedMediaBundles !== []
      ? ['target_bundles' => array_combine($allowedMediaBundles, $allowedMediaBundles)]
      : [];

    return [
      '#type' => 'details',
      '#title' => new TranslatableMarkup('Bundle icon (Media)'),
      '#open' => TRUE,
      'preview' => $this->iconManager->buildIconRenderArray($currentMediaId, (string) $bundle->label(), 48),
      'icon_media' => [
        '#type' => 'entity_autocomplete',
        '#title' => new TranslatableMarkup('Icon media item'),
        '#description' => new TranslatableMarkup('Select an existing Media item (or <a href=":url" target="_blank">create a new Media item</a>) to use as this combi group\'s icon. Allowed formats: @exts.', [
          ':url' => '/media/add',
          '@exts' => implode(', ', $this->settings->getAllowedIconExtensions()),
        ]),
        '#target_type' => 'media',
        '#selection_settings' => $selectionSettings,
        '#default_value' => $currentMedia,
      ],
    ];
  }

  /**
   *
   */
  private function validateSelectedIconMedia(int $mediaId, FormStateInterface $form_state): void {
    $media = $this->entityTypeManager->getStorage('media')->load($mediaId);
    if (!$media instanceof MediaInterface) {
      return;
    }

    $sourceField = $media->getSource()->getConfiguration()['source_field'] ?? NULL;
    $file = (is_string($sourceField) && $media->hasField($sourceField)) ? $media->get($sourceField)->entity : NULL;
    if (!$file instanceof FileInterface) {
      return;
    }

    $bundleId = (string) ($form_state->getValue('id') ?: $this->entity->id());
    foreach ($this->iconManager->validateAndNormalizeIconFile($file, $bundleId) as $error) {
      $form_state->setErrorByName('icon_media', $error);
    }
  }

}
