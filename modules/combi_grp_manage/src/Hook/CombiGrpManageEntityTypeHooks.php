<?php

declare(strict_types=1);

namespace Drupal\combi_grp_manage\Hook;

use Drupal\combi_grp_manage\CombiGrpManageFieldListBuilder;
use Drupal\combi_grp_manage\CombiGrpManageListBuilder;
use Drupal\combi_grp_manage\Form\CombiGrpManageTypeDeleteForm;
use Drupal\combi_grp_manage\Form\CombiGrpManageTypeForm;
use Drupal\Core\Hook\Attribute\Hook;

final readonly class CombiGrpManageEntityTypeHooks {

  #[Hook('entity_type_alter')]
  public function entityTypeAlter(array &$entityTypes): void {
    if (isset($entityTypes['field_config'])) {
      $entityTypes['field_config']->setHandlerClass('list_builder', CombiGrpManageFieldListBuilder::class);
    }

    if (!isset($entityTypes['combi_grp_type'])) {
      return;
    }

    /** @var \Drupal\Core\Config\Entity\ConfigEntityTypeInterface $type */
    $type = $entityTypes['combi_grp_type'];
    $type->set('admin_permission', 'administer combi grp types');
    $type->setHandlerClass('list_builder', CombiGrpManageListBuilder::class);
    $type->setFormClass('add', CombiGrpManageTypeForm::class);
    $type->setFormClass('edit', CombiGrpManageTypeForm::class);
    $type->setFormClass('delete', CombiGrpManageTypeDeleteForm::class);

    $type->setLinkTemplate('collection', '/admin/structure/combi-grp-types');
    $type->setLinkTemplate('edit-form', '/admin/structure/combi-grp-types/manage/{combi_grp_type}');
    $type->setLinkTemplate('delete-form', '/admin/structure/combi-grp-types/manage/{combi_grp_type}/delete');
  }

}

