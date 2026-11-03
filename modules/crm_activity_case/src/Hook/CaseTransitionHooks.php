<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\crm_activity\Entity\ActivityInterface;
use Drupal\crm_activity_case\Service\TransitionRecorder;
use Drupal\crm_case\Entity\CrmCaseInterface;

/**
 * Publishes records atomically with case saves and protects their audit origin.
 */
final class CaseTransitionHooks {

  /**
   * Constructs the transition hooks.
   */
  public function __construct(private readonly TransitionRecorder $recorder) {}

  /**
   * Implements hook_crm_case_update().
   */
  #[Hook('crm_case_update')]
  public function updated(CrmCaseInterface $case): void {
    $this->recorder->record($case);
  }

  /**
   * Implements hook_crm_activity_access().
   */
  #[Hook('crm_activity_access')]
  public function access(ActivityInterface $activity, string $operation): AccessResult {
    $read = in_array($operation, ['view', 'view label'], TRUE);
    return AccessResult::forbiddenIf($activity->bundle() === 'case_transition' && !$read)
      ->addCacheableDependency($activity);
  }

  /**
   * Implements hook_crm_activity_create_access().
   */
  #[Hook('crm_activity_create_access')]
  public function createAccess($account, array $context, $bundle): AccessResult {
    return AccessResult::forbiddenIf($bundle === 'case_transition');
  }

}
