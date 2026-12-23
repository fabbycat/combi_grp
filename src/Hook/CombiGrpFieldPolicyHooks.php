<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Hook;

use Drupal\combi_grp\Contract\CombiGrpSettingsInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 *
 */
final readonly class CombiGrpFieldPolicyHooks {

  public function __construct(
    #[Autowire(service: 'plugin.manager.field.field_type')]
    private FieldTypePluginManagerInterface $fieldTypeManager,
    private ConfigFactoryInterface $configFactory,
    private CombiGrpSettingsInterface $settings,
  ) {}

  /**
 *
 */
  #[Hook('modules_installed')]
  public function onModulesInstalled(array $modules): void {
    if ($modules === []) {
      return;
    }

    $config = $this->configFactory->getEditable(CombiGrpSettingsInterface::CONFIG_NAME);
    $policies = (array) ($config->get('field_type_policies') ?? []);
    if ($policies === []) {
      return;
    }

    $changed = FALSE;
    foreach ($this->fieldTypeManager->getDefinitions() as $fieldTypeId => $definition) {
      $typeId = (string) $fieldTypeId;
      $provider = (string) ($definition['provider'] ?? '');
      $category = (string) ($definition['category'] ?? 'general');

      if (str_starts_with($typeId, 'combi_grp_ref') || !in_array($provider, $modules, TRUE)) {
        continue;
      }

      if ($this->shouldAutoAllowCategory($category) && $this->appendFieldType($policies, $category, $typeId)) {
        $changed = TRUE;
      }
    }

    if ($changed) {
      $config->set('field_type_policies', $policies)->save();
    }
  }

  /**
   *
   */
  private function shouldAutoAllowCategory(string $category): bool {
    $policy = $this->settings->getFieldCategoryPolicy($category);
    return $policy['allow_all'] || $policy['allow_on_install'] || $policy['allow_on_create'];
  }

  /**
   * @param array<string, mixed> $policies
   */
  private function appendFieldType(array &$policies, string $category, string $fieldTypeId): bool {
    $existing = (array) ($policies[$category]['field_types'] ?? []);
    if (in_array($fieldTypeId, $existing, TRUE)) {
      return FALSE;
    }

    $existing[] = $fieldTypeId;
    $policies[$category]['field_types'] = $existing;
    return TRUE;
  }

}
