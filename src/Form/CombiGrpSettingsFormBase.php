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
   * @param array<string, mixed> $overrides
   */
  protected function buildDetailsGroup(TranslatableMarkup $title, array $overrides = []): array {
    return [
      '#type' => 'details',
      '#title' => $title,
      '#open' => TRUE,
      '#tree' => FALSE,
    ] + $overrides;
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
   * Resolves current checked keys from either AJAX user input or saved defaults.
   *
   * @param string[] $checkboxParents
   * @param array<string, mixed> $options
   * @param string[] $savedDefaults
   *
   * @return string[]
   */
  protected function resolveBulkCheckboxSelection(
    FormStateInterface $formState,
    array $checkboxParents,
    array $options,
    array $savedDefaults,
  ): array {
    $userInput = self::readNestedValue($formState->getUserInput(), $checkboxParents);
    if (is_array($userInput)) {
      return array_values(array_map('strval', array_filter($userInput)));
    }

    return array_values(array_intersect($savedDefaults, array_map('strval', array_keys($options))));
  }

  /**
   * Builds reusable "Select All" and "Deselect All" AJAX buttons for a checkboxes element.
   *
   * @param string[] $groupParents
   * @param string[] $checkboxParents
   * @param string[] $optionKeys
   */
  protected function buildBulkCheckboxActions(
    string $uniqueSuffix,
    array $groupParents,
    array $checkboxParents,
    array $optionKeys,
    string $wrapperId,
  ): array {
    $base = [
      '#type' => 'submit',
      '#submit' => [[static::class, 'bulkCheckboxToggleSubmit']],
      '#limit_validation_errors' => [],
      '#disabled' => $optionKeys === [],
      '#combi_group_parents' => $groupParents,
      '#combi_checkbox_parents' => $checkboxParents,
      '#combi_option_keys' => $optionKeys,
      '#ajax' => ['callback' => [static::class, 'ajaxRefreshBulkWrapper'], 'wrapper' => $wrapperId],
    ];

    return [
      '#type' => 'actions',
      'select_all' => $base + [
        '#name' => 'select_all_' . $uniqueSuffix,
        '#value' => new TranslatableMarkup('Select All'),
        '#combi_select_all' => TRUE,
      ],
      'deselect_all' => $base + [
        '#name' => 'deselect_all_' . $uniqueSuffix,
        '#value' => new TranslatableMarkup('Deselect All'),
        '#combi_select_all' => FALSE,
      ],
    ];
  }

  /**
   *
   */
  public static function bulkCheckboxToggleSubmit(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    $checkboxParents = (array) ($trigger['#combi_checkbox_parents'] ?? []);
    $optionKeys = (array) ($trigger['#combi_option_keys'] ?? []);
    if ($checkboxParents === [] || $form === []) {
      return;
    }

    $selected = !empty($trigger['#combi_select_all']) ? array_combine($optionKeys, $optionKeys) : [];
    $userInput = $form_state->getUserInput();
    self::writeNestedValue($userInput, $checkboxParents, $selected);
    $form_state->setUserInput($userInput);
    $form_state->setRebuild();
  }

  /**
   *
   */
  public static function ajaxRefreshBulkWrapper(array &$form, FormStateInterface $form_state): array {
    $trigger = $form_state->getTriggeringElement();
    $groupParents = (array) ($trigger['#combi_group_parents'] ?? []);
    $target = $groupParents !== [] ? self::readNestedValue($form, $groupParents) : NULL;
    return is_array($target) ? $target : $form;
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

  /**
   * @param array<string|int, mixed> $source
   * @param array<int, string|int> $parents
   */
  private static function readNestedValue(array $source, array $parents): mixed {
    $current = $source;
    foreach ($parents as $key) {
      if (!is_array($current) || !array_key_exists($key, $current)) {
        return NULL;
      }
      $current = $current[$key];
    }
    return $current;
  }

  /**
   * @param array<string|int, mixed> $target
   * @param array<int, string|int> $parents
   */
  private static function writeNestedValue(array &$target, array $parents, mixed $value): void {
    $current = &$target;
    foreach ($parents as $key) {
      if (!isset($current[$key]) || !is_array($current[$key])) {
        $current[$key] = [];
      }
      $current = &$current[$key];
    }
    $current = $value;
  }

}
