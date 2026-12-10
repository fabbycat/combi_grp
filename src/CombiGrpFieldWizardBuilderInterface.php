<?php

declare(strict_types=1);

namespace Drupal\combi_grp;

/**
 * Defines an interface for building Field UI category cards and libraries.
 */
interface CombiGrpFieldWizardBuilderInterface {

  /**
   * Attaches all registered field type category icon libraries to a form.
   *
   * Includes libraries declared on category plugins as well as fallback
   * category alterations (such as link, comment, and media icons).
   *
   * @param array &$form
   *   The renderable form array to attach libraries to.
   */
  public function attachCategoryLibraries(array &$form): void;

  /**
   * Builds the Field UI card grid for selecting field types or categories.
   *
   * @param array $allowedDefinitions
   *   An associative array of allowed field type plugin definitions keyed by
   *   plugin ID.
   * @param string $submitCallback
   *   The form submit handler method name (e.g., '::stepOneSubmit') triggered
   *   when a card is clicked.
   * @param string $ajaxCallback
   *   The form AJAX callback method name (e.g., '::ajaxRefreshModal').
   * @param string $wrapperId
   *   The HTML wrapper element ID replaced by the AJAX response.
   *
   * @return array
   *   A render array containing the Field UI card grid container.
   */
  public function buildCategoryCards(array $allowedDefinitions, string $submitCallback, string $ajaxCallback, string $wrapperId): array;

}
