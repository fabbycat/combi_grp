<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Contract;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;

interface CombiGrpAccessManagerInterface {

  public function checkItemAccess(CombiGrpItemInterface $item, string $operation, AccountInterface $account): AccessResultInterface;

  public function checkCreateAccess(AccountInterface $account, ?string $bundleId = NULL): AccessResultInterface;

}
