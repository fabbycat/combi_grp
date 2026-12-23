<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Form;

use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
abstract class CombiGrpSettingsFormBase extends ConfigFormBase {

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    protected readonly CombiGrpSettingsInterface $combiGrpSettings,
  ) {
    parent::__construct($config_factory, $typedConfigManager);
  }

  /**
   *
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get(CombiGrpSettingsInterface::class),
    );
  }

  /**
   *
   */
  abstract protected function getPrimaryConfigName(): string;

  /**
   *
   */
  protected function getEditableConfigNames(): array {
    return [$this->getPrimaryConfigName()];
  }

  /**
   *
   */
  protected function getFieldsAdminUrl(): Url {
    return new Url(CombiGrpSettingsInterface::FIELDS_ADMIN_ROUTE);
  }

  /**
   *
   */
  protected function buildDetailsGroup(TranslatableMarkup $title, bool $open = TRUE, bool $tree = FALSE): array {
    return [
      '#type' => 'details',
      '#title' => $title,
      '#open' => $open,
      '#tree' => $tree,
    ];
  }

  /**
   *
   */
  protected function buildLimitElement(
    TranslatableMarkup $title,
    TranslatableMarkup $description,
    int $defaultValue,
    int $min = 0,
  ): array {
    return [
      '#type' => 'number',
      '#title' => $title,
      '#description' => $description,
      '#default_value' => $defaultValue,
      '#min' => $min,
      '#step' => 1,
      '#required' => TRUE,
    ];
  }

  /**
   *
   */
  protected function buildDimensionPair(int $defaultWidth, int $defaultHeight, array $states = []): array {
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['container-inline']],
      '#states' => $states,
      'max_width' => $this->buildLimitElement(
        new TranslatableMarkup('Maximum width (px)'),
        new TranslatableMarkup('0 = unlimited'),
        $defaultWidth,
      ),
      'max_height' => $this->buildLimitElement(
        new TranslatableMarkup('Maximum height (px)'),
        new TranslatableMarkup('0 = unlimited'),
        $defaultHeight,
      ),
    ];
  }

  /**
   *
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->saveConfiguration($form, $form_state);
    parent::submitForm($form, $form_state);
  }

  /**
   *
   */
  abstract protected function saveConfiguration(array $form, FormStateInterface $form_state): void;

}
