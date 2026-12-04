<?php

declare(strict_types=1);

namespace Drupal\crm_activity_participant_test\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;

/**
 * Grants entity editing independently of contact visibility in browser tests.
 */
final class ParticipantAccessHooks {

  /**
   * Implements hook_ENTITY_TYPE_access() for activity and case entities.
   */
  #[Hook('crm_activity_access')]
  #[Hook('crm_case_access')]
  public function access(EntityInterface $entity, string $operation, AccountInterface $account): AccessResultInterface {
    return $operation === 'update'
      ? AccessResult::allowedIfHasPermission($account, 'edit records with restricted contacts for testing')
      : AccessResult::neutral();
  }

}
