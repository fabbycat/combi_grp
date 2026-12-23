<?php

declare(strict_types=1);

namespace Drupal\combi_grp_views\Plugin\views\field;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

#[ViewsField('combi_grp_views_hierarchy_indent')]
final class CombiGrpViewsHierarchyIndent extends FieldPluginBase {

  public function query(): void {
    // Computed from the loaded entity's level.
  }

  protected function defineOptions(): array {
    $options = parent::defineOptions();
    $options['indent_token'] = ['default' => '— '];
    return $options;
  }

  public function buildOptionsForm(&$form, FormStateInterface $form_state): void {
    parent::buildOptionsForm($form, $form_state);

    $form['indent_token'] = [
      '#type' => 'textfield',
      '#title' => new TranslatableMarkup('Indentation prefix per level'),
      '#default_value' => (string) $this->options['indent_token'],
      '#size' => 10,
    ];
  }

  public function render(ResultRow $values): string {
    $entity = $this->getEntity($values);
    if (!$entity instanceof CombiGrpItemInterface) {
      return '';
    }

    $level = $entity->getLevel();
    return $level > 0 ? str_repeat((string) $this->options['indent_token'], $level) : '';
  }

}
