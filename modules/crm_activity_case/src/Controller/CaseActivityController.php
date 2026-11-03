<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Controller;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Session\AccountInterface;
use Drupal\crm_activity\Controller\ActivityController;
use Drupal\crm_case\Entity\CrmCaseInterface;

/**
 * Lists readable activities attached to one readable case.
 */
class CaseActivityController extends ActivityController {

  /**
   * Checks case and activity collection permissions.
   */
  public function caseAccess(CrmCaseInterface $crm_case, AccountInterface $account): AccessResult {
    return $this->collectionAccess($account)->andIf($crm_case->access('view', $account, TRUE))
      ->addCacheableDependency($crm_case)->addCacheContexts(['user'])->setCacheMaxAge(0);
  }

  /**
   * Builds a case timeline without retaining filters on the shared builder.
   */
  public function casePage(CrmCaseInterface $crm_case): array {
    /** @var \Drupal\crm_activity_case\ListBuilder\CaseActivityListBuilder $builder */
    $builder = clone $this->entityTypeManager()->getListBuilder('crm_activity');
    return $builder->forCase((int) $crm_case->id())->render();
  }

}
