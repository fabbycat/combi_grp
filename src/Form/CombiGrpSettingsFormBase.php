<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Form;

use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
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
   * Returns the primary config object name managed by this form.
   */
  abstract protected function getPrimaryConfigName(): string;

  /**
   *
   */
  protected function getEditableConfigNames(): array {
    return [$this->getPrimaryConfigName()];
  }

  /**
   * Builds a standardized positive-integer limit input element (0 = unlimited).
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
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->saveConfiguration($form, $form_state);
    parent::submitForm($form, $form_state);
  }

  /**
   * Persists submitted form values into the editable config object.
   */
  abstract protected function saveConfiguration(array $form, FormStateInterface $form_state): void;

}
