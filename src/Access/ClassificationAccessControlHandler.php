<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Protects classifications and prevents deletion of referenced settings.
 */
class ClassificationAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    if ($operation === 'view' || $operation === 'view label') {
      return AccessResult::allowed();
    }
    if ($operation === 'delete' && $entity->isUsed()) {
      return AccessResult::forbidden()->addCacheTags(['crm_activity_list']);
    }
    return AccessResult::allowedIfHasPermissions($account, ['administer crm activity', 'administer crm'], 'OR');
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL) {
    return AccessResult::allowedIfHasPermissions($account, ['administer crm activity', 'administer crm'], 'OR');
  }

}
