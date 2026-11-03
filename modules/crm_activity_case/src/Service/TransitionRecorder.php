<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Service;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\crm_case\Entity\CrmCaseInterface;

/**
 * Writes activities inside the case save transaction, deduplicated by log ID.
 */
final class TransitionRecorder {

  /**
   * Pending transitions, tied to the exact mutable case object.
   *
   * @var \WeakMap<\Drupal\crm_case\Entity\CrmCaseInterface, array>
   */
  private \WeakMap $pending;

  /**
   * Constructs the recorder.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
  ) {
    $this->pending = new \WeakMap();
  }

  /**
   * Remembers a log without creating any public activity.
   */
  public function stage(CrmCaseInterface $case, ContentEntityInterface $log): void {
    $pending = $this->pending[$case] ?? [];
    $pending[(int) $log->id()] = [
      'revision' => $case->getRevisionId(),
      'uuid' => $log->uuid(),
      'from' => $log->get('from_state')->value,
      'to' => $log->get('to_state')->value,
      'uid' => $log->get('uid')->target_id,
      'message' => $log->get('message')->value,
      'created' => $log->get('created')->value,
    ];
    $this->pending[$case] = $pending;
  }

  /**
   * Records the saved state inside the surrounding entity storage transaction.
   */
  public function record(CrmCaseInterface $case): void {
    $pending = $this->pending[$case] ?? [];
    if (!$pending) {
      return;
    }
    // Consult persistent identities on every attempt, including after rollback.
    $existing = $this->database->select('crm_activity_case_transition', 'record')
      ->fields('record', ['log_id'])->condition('log_id', array_keys($pending), 'IN')
      ->execute()->fetchCol();
    $pending = array_diff_key($pending, array_flip($existing));
    if (!$pending) {
      return;
    }
    $logs = $this->database->select('crm_case_activity', 'log')
      ->fields('log', ['id', 'uuid'])->condition('id', array_keys($pending), 'IN')
      ->condition('case_id', $case->id())->execute()->fetchAllKeyed();
    foreach ($pending as $log_id => $log) {
      if (($logs[$log_id] ?? NULL) !== $log['uuid']) {
        throw new EntityStorageException('The original transition log no longer exists. Reload and retry.');
      }
    }
    /** @var \Drupal\crm_case\Entity\CrmCaseInterface|null $original */
    $original = $case->getOriginal();
    $state = $original?->getWorkflowState();
    foreach ($pending as $log) {
      if ($state !== $log['from'] || (string) $original?->getRevisionId() !== (string) $log['revision']) {
        throw new EntityStorageException('The case changed after its transition was prepared. Reload and retry.');
      }
      $state = $log['to'];
    }
    if (!$case->isDefaultRevision() || $state !== $case->getWorkflowState()) {
      throw new EntityStorageException('The saved case state does not match its pending transitions.');
    }
    $client = $case->get('contact_id')->entity;
    /** @var \Drupal\crm_activity\Entity\ActivityStatus|null $status */
    $status = $this->entityTypeManager->getStorage('crm_activity_status')->load('case_recorded');
    if (!$client || !$status || $status->getCategory() !== 'completed' || !$this->entityTypeManager->getStorage('crm_activity_type')->load('case_transition')) {
      throw new EntityStorageException('A case client, case_transition type, and completed case_recorded status are required.');
    }
    foreach ($pending as $log_id => $log) {
      $activity = $this->entityTypeManager->getStorage('crm_activity')->create([
        'type' => 'case_transition',
        'subject' => mb_substr('Case transition: ' . $log['from'] . ' → ' . $log['to'], 0, 255),
        'activity_date' => gmdate('Y-m-d\TH:i:s', (int) $log['created']),
        'case' => $case->id(),
        'targets' => [$client->id()],
        'status' => 'case_recorded',
        'details' => ['value' => $log['message'], 'format' => 'plain_text'],
        'uid' => $log['uid'],
        'generated' => TRUE,
      ]);
      $activity->save();
      $this->database->insert('crm_activity_case_transition')->fields([
        'log_id' => $log_id,
        'activity_id' => $activity->id(),
        'case_id' => $case->id(),
        'revision_id' => $case->getRevisionId(),
      ])->execute();
    }
    // Keep staged data: a later hook or outer transaction may still roll back.
    // WeakMap releases it with the case; persisted IDs prevent duplicates.
  }

}
