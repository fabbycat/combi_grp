<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Form;

use Drupal\combi_grp\Plugin\CombiGrpAdminConfigManager;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Base configuration form enforcing Twig theming and plugin section injection.
 *
 * Design Pattern: Template Method.
 * All administrative configuration forms in Combi Group and its submodules
 * extend this base class rather than extending Drupal's ConfigFormBase
 * directly. It standardises three behaviours across every settings tab:
 * 1. Presentation: Wraps the rendered form in the 'combi_grp_config_page'
 *    Twig theme hook so intro copy and layout markup stay out of PHP.
 * 2. Extensibility: Queries CombiGrpAdminConfigManager for any
 *    #[CombiGrpAdminConfig] plugins whose 'target_form' matches getFormId(),
 *    wrapping each plugin's fields in a collapsible <details> element.
 * 3. Lifecycle Delegation: Automatically runs validateSectionForm() and
 *    submitSectionForm() on all attached section plugins during form
 *    validation and submission.
 *
 * @see \Drupal\combi_grp\Attribute\CombiGrpAdminConfig
 * @see \Drupal\combi_grp\Plugin\CombiGrpAdminConfigManager
 * @see \Drupal\combi_grp\Plugin\CombiGrpAdminConfig\CombiGrpAdminConfigInterface
 */
abstract class CombiGrpAdminConfigFormBase extends ConfigFormBase {

  /**
   * Constructs a CombiGrpAdminConfigFormBase object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory used by ConfigFormBase to load and save
   *   editable configuration objects.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed configuration manager used to validate config schema rules.
   * @param \Drupal\combi_grp\Plugin\CombiGrpAdminConfigManager $sectionManager
   *   The plugin manager responsible for discovering and instantiating
   *   #[CombiGrpAdminConfig] section plugins targeting this form.
   */
  public function __construct(
    ConfigFactoryInterface $configFactory,
    TypedConfigManagerInterface $typedConfigManager,
    protected CombiGrpAdminConfigManager $sectionManager,
  ) {
    parent::__construct($configFactory, $typedConfigManager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('plugin.manager.combi_grp_settings_section'),
    );
  }

  /**
   * Builds the core form elements specific to this configuration page.
   *
   * Subclasses implement this method instead of overriding buildForm(). Return
   * only the form elements belonging to the base page; submit buttons, Twig
   * theme wrappers, and third-party plugin sections are attached automatically
   * by CombiGrpAdminConfigFormBase::buildForm().
   *
   * @param array<string, mixed> $form
   *   An associative array containing the initial structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return array<string, mixed>
   *   The form structure populated with this page's base configuration fields.
   */
  abstract protected function buildBaseForm(array $form, FormStateInterface $form_state): array;

  /**
   * Returns optional introductory summary text rendered by the Twig template.
   *
   * Subclasses can override this method to provide plain or translated
   * explanatory copy for the top of the settings page without embedding raw
   * '<p>' or '<div>' HTML tags inside buildBaseForm().
   *
   * @return string|null
   *   The introductory summary text passed to '#page_summary' in
   *   combi-grp-config-page.html.twig, or NULL to omit the summary block.
   */
  protected function getPageSummary(): ?string {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#theme'] = 'combi_grp_admin_config_page';
    $form['#page_summary'] = $this->getPageSummary();

    $form = $this->buildBaseForm($form, $form_state);
    $this->attachPluginSections($form, $form_state);

    return parent::buildForm($form, $form_state);
  }

  /**
   * Attaches all CombiGrpAdminConfig plugins targeting this form ID.
   *
   * Iterates over matching section plugins sorted by weight, creates a
   * '#tree => TRUE' collapsible <details> container under
   * $form['sections'][$pluginId], and lets each plugin populate its fields.
   *
   * @param array<string, mixed> $form
   *   The form render array, modified in place by reference.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  protected function attachPluginSections(array &$form, FormStateInterface $form_state): void {
    foreach ($this->sectionManager->getSectionsForForm($this->getFormId()) as $pluginId => $section) {
      $def = $section->getPluginDefinition();
      $form['sections'][$pluginId] = [
        '#type' => 'details',
        '#title' => $def['title'],
        '#description' => $def['description'] ?? NULL,
        '#open' => TRUE,
        '#tree' => TRUE,
        '#weight' => $def['weight'] ?? 0,
      ];
      $form['sections'][$pluginId] = $section->buildSectionForm($form['sections'][$pluginId], $form_state);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    foreach ($this->sectionManager->getSectionsForForm($this->getFormId()) as $section) {
      $section->validateSectionForm($form, $form_state);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    foreach ($this->sectionManager->getSectionsForForm($this->getFormId()) as $section) {
      $section->submitSectionForm($form, $form_state);
    }
    parent::submitForm($form, $form_state);
  }

}
