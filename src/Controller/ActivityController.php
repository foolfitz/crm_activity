<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Controller;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Session\AccountInterface;
use Drupal\crm\Entity\ContactInterface;

/**
 * Provides activity collection access and contact timelines.
 */
class ActivityController extends ControllerBase {

  /**
   * Allows readers of any activity bundle to open the filtered collection.
   */
  public function collectionAccess(AccountInterface $account): AccessResult {
    $permissions = ['administer crm', 'view any crm activity'];
    foreach ($this->entityTypeManager()->getStorage('crm_activity_type')->loadMultiple() as $type) {
      $permissions[] = "view any {$type->id()} crm activity";
    }
    return AccessResult::allowedIfHasPermissions($account, $permissions, 'OR')
      ->addCacheTags($this->entityTypeManager()->getDefinition('crm_activity_type')->getListCacheTags());
  }

  /**
   * Checks access to a contact's activity tab.
   */
  public function contactAccess(ContactInterface $crm_contact, AccountInterface $account): AccessResult {
    return $this->collectionAccess($account)
      ->andIf($crm_contact->access('view', $account, TRUE))
      ->addCacheableDependency($crm_contact)
      ->addCacheContexts(['user'])
      ->setCacheMaxAge(0);
  }

  /**
   * Lists activities involving a contact in any participant role.
   */
  public function contactPage(ContactInterface $crm_contact): array {
    // A fresh builder prevents contact filters leaking into other collections.
    /** @var \Drupal\crm_activity\ListBuilder\ActivityListBuilder $builder */
    $builder = clone $this->entityTypeManager()->getListBuilder('crm_activity');
    return $builder->forContact((int) $crm_contact->id())->render();
  }

}
