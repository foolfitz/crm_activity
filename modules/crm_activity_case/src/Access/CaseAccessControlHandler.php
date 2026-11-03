<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\crm_case\Access\CrmCaseAccessControlHandler;

/**
 * Requires case permissions and readable client and owner contacts.
 */
class CaseAccessControlHandler extends CrmCaseAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    if (!in_array($operation, ['view', 'view label', 'update', 'delete'], TRUE)) {
      // Historical references need a separate revision access contract.
      return AccessResult::forbidden()->setCacheMaxAge(0);
    }
    /** @var \Drupal\crm_case\Entity\CrmCaseInterface $entity */
    /** @var \Drupal\Core\Access\AccessResult $result */
    $result = parent::checkAccess($entity, $operation === 'view label' ? 'view' : $operation, $account);
    $result->addCacheableDependency($entity)->addCacheContexts(['user'])->setCacheMaxAge(0);
    foreach (['contact_id', 'owner'] as $field) {
      if ($field === 'owner' && $entity->get($field)->isEmpty()) {
        continue;
      }
      $contact = $entity->get($field)->entity;
      if (!$contact || $contact->isNew()) {
        return AccessResult::forbidden()->addCacheableDependency($result)->setCacheMaxAge(0);
      }
      $result = $result->andIf($contact->access('view', $account, TRUE))->addCacheableDependency($contact);
    }
    return $result->setCacheMaxAge(0);
  }

}
