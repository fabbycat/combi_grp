<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Hook;

use Drupal\combi_grp\Contract\CombiGrpHierarchyTableHelperInterface;
use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
final readonly class CombiGrpManagePolicyHooks {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CombiGrpSettingsInterface $settings,
    private CombiGrpHierarchyTableHelperInterface $tableHelper,
    private RequestStack $requestStack,
  ) {}

  /**
 *
 */
  #[Hook('form_field_ui_field_storage_add_form_alter')]
  public function enforceFieldUiPolicies(array &$form, FormStateInterface $formState): void {
    $formState->set('combi_grp_policies_checked', TRUE);
    $request = $this->requestStack->getCurrentRequest();
    $entityTypeId = (string) ($request?->attributes->get('entity_type_id') ?? '');
    if ($entityTypeId === '') {
      return;
    }

    if ($entityTypeId === 'combi_grp') {
      $this->filterCombiGrpFieldOptions($form);
      return;
    }

    $bundleEntityType = $this->entityTypeManager->getDefinition($entityTypeId)->getBundleEntityType();
    $bundleParam = $bundleEntityType !== NULL
      ? $request?->attributes->get($bundleEntityType)
      : ($request?->attributes->get('bundle') ?? $entityTypeId);
    $bundleId = $bundleParam instanceof EntityInterface ? (string) $bundleParam->id() : (string) $bundleParam;

    if ($bundleId !== '' && !$this->settings->isHostBundleAllowed($entityTypeId, $bundleId)) {
      unset(
        $form['new_storage_type']['#options']['Combi Group'],
        $form['new_storage_type']['#options']['combi_grp'],
        $form['add']['new_storage_type']['#options']['Combi Group'],
        $form['add']['new_storage_type']['#options']['combi_grp'],
      );
    }
  }

  /**
   *
   */
  private function filterCombiGrpFieldOptions(array &$form): void {
    $predicate = fn(string $typeId, string $category): bool => $this->settings->isFieldTypeAllowed($typeId, $category);

    if (isset($form['new_storage_type']['#options']) && is_array($form['new_storage_type']['#options'])) {
      $form['new_storage_type']['#options'] = $this->tableHelper->filterFieldStorageOptions($form['new_storage_type']['#options'], $predicate);
    }
    if (isset($form['add']['new_storage_type']['#options']) && is_array($form['add']['new_storage_type']['#options'])) {
      $form['add']['new_storage_type']['#options'] = $this->tableHelper->filterFieldStorageOptions($form['add']['new_storage_type']['#options'], $predicate);
    }
  }

}
