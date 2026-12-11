<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Plugin\CombiGrpAdminConfigApi;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\PluginBase;

/**
 * Base class for CombiGrpAdminConfigApi plugins.
 */
abstract class CombiGrpAdminConfigApiBase extends PluginBase implements CombiGrpAdminConfigApiInterface {

  /**
   * {@inheritdoc}
   */
  public function validateSectionForm(array &$form, FormStateInterface $form_state): void {}

}
