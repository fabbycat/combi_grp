<?php

declare(strict_types=1);

namespace Drupal\combi_grp_views\Plugin\views\field;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpRollupExtractorInterface;
use Drupal\combi_grp\ValueObject\CombiGrpRollupOptions;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 *
 */
#[ViewsField('combi_grp_views_rollup_text')]
final class CombiGrpViewsRollupText extends FieldPluginBase {

  private CombiGrpRollupExtractorInterface $rollupExtractor;

  /**
   *
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->rollupExtractor = $container->get(CombiGrpRollupExtractorInterface::class);
    return $instance;
  }

  /**
   *
   */
  public function query(): void {
    // Computed from the loaded entity; no extra SQL column required.
  }

  /**
   *
   */
  protected function defineOptions(): array {
    $options = parent::defineOptions();
    $options['max_depth'] = ['default' => 0];
    $options['separator'] = ['default' => ' '];
    return $options;
  }

  /**
   *
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state): void {
    parent::buildOptionsForm($form, $form_state);

    $form['max_depth'] = [
      '#type' => 'number',
      '#title' => new TranslatableMarkup('Maximum traversal depth'),
      '#description' => new TranslatableMarkup('Maximum nested depth to include (0 = unlimited).'),
      '#default_value' => (int) $this->options['max_depth'],
      '#min' => 0,
      '#step' => 1,
    ];

    $form['separator'] = [
      '#type' => 'textfield',
      '#title' => new TranslatableMarkup('Text separator'),
      '#default_value' => (string) $this->options['separator'],
      '#size' => 10,
    ];
  }

  /**
   *
   */
  public function render(ResultRow $values): string {
    $entity = $this->getEntity($values);
    if (!$entity instanceof CombiGrpItemInterface) {
      return '';
    }

    $maxDepth = (int) $this->options['max_depth'];
    $options = new CombiGrpRollupOptions(
      maxDepth: $maxDepth > 0 ? $maxDepth : NULL,
      separator: (string) $this->options['separator'],
    );

    return $this->rollupExtractor->flattenBranchText($entity, $options);
  }

}
