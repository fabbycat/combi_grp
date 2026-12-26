<?php

declare(strict_types=1);

namespace Drupal\combi_grp_type\Contract;

use Drupal\combi_grp\ValueObject\CombiGrpFieldAttachmentOptions;
use Drupal\Core\Field\FieldConfigInterface;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
interface CombiGrpTypeBundleManagerInterface {

  /**
   *
   */
  public function ensureBundle(
    string $bundleId,
    string $label,
    array $levels = [],
    string $description = '',
  ): CombiGrpTypeInterface;

  /**
   *
   */
  public function attachFieldToBundle(
    string $bundleId,
    string $fieldName,
    string $fieldType,
    ?CombiGrpFieldAttachmentOptions $options = NULL,
  ): FieldConfigInterface;

}
