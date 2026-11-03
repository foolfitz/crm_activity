<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\crm_case\Entity\CrmCaseInterface;
use Drupal\crm_case\Service\CaseWorkflowManager;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Captures the exact upstream log created by a transition, without publishing.
 */
class TransitionWorkflowManager extends CaseWorkflowManager {

  /**
   * Constructs the workflow manager with a transaction-bound recorder.
   */
  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    EventDispatcherInterface $event_dispatcher,
    private readonly TransitionRecorder $recorder,
  ) {
    parent::__construct($entity_type_manager, $event_dispatcher);
  }

  /**
   * {@inheritdoc}
   */
  public function applyTransition(CrmCaseInterface $case, string $transition_id, AccountInterface $user, ?string $message = NULL): void {
    if ($case->isNew()) {
      throw new \InvalidArgumentException('Save the case before applying a transition.');
    }
    parent::applyTransition($case, $transition_id, $user, $message);
  }

  /**
   * {@inheritdoc}
   */
  protected function createCaseActivity(CrmCaseInterface $case, string $from_state, string $to_state, AccountInterface $user, ?string $message): void {
    /** @var \Drupal\crm_case\Entity\CaseActivity $log */
    $log = $this->entityTypeManager->getStorage('crm_case_activity')->create([
      'case_id' => $case->id(),
      'activity_type' => 'transition',
      'from_state' => $from_state,
      'to_state' => $to_state,
      'uid' => $user->id(),
      'message' => $message,
    ]);
    $log->save();
    $this->recorder->stage($case, $log);
  }

}
