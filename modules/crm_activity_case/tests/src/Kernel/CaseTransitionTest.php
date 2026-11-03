<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity_case\Kernel;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\crm_case\Event\CaseTransitionEvent;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests real SQL transaction boundaries, exact log identities, and retries.
 */
#[Group('crm_activity_case')]
#[RunTestsInSeparateProcesses]
class CaseTransitionTest extends CaseKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['crm_activity_case_test'];

  /**
   * Tests deferred recording, chained transitions, authorship, and identity.
   */
  public function testCommittedTransitions(): void {
    $case = $this->caseEntity();
    $actor = $this->createUser(['administer crm']);
    $workflow = $this->container->get('crm_case.workflow_manager');
    $events = 0;
    $this->container->get('event_dispatcher')->addListener(CaseTransitionEvent::EVENT_NAME, function () use (&$events): void {
      $events++;
      $this->assertEquals(0, $this->activities()->getQuery()->accessCheck(FALSE)->count()->execute());
    });
    $workflow->applyTransition($case, 'open', $actor, '<script>raw message</script>');
    $workflow->applyTransition($case, 'start_work', $actor, 'Start work');
    $this->assertSame(2, $events);
    $this->assertEquals(0, $this->activities()->getQuery()->accessCheck(FALSE)->count()->execute());
    $case->save();
    $activities = $this->activities()->loadMultiple();
    $this->assertCount(2, $activities);
    /** @var \Drupal\crm_activity\Entity\ActivityInterface $first */
    $first = reset($activities);
    $this->assertSame('Case transition: new → open', $first->label());
    $this->assertEquals($case->id(), $first->get('case')->target_id);
    $this->assertEquals($case->get('contact_id')->target_id, $first->get('targets')->target_id);
    $this->assertEquals($actor->id(), $first->get('uid')->target_id);
    $this->assertTrue((bool) $first->get('generated')->value);
    $this->assertSame('case_recorded', $first->get('status')->target_id);
    $this->assertSame('plain_text', $first->get('details')->format);
    $this->assertSame('<script>raw message</script>', $first->get('details')->value);
    $this->assertTrue($first->get('source')->isEmpty());
    $this->assertFalse($first->access('update', $actor));
    $this->assertFalse($first->access('delete', $actor));
    $this->assertFalse($this->entityTypeManager->getAccessControlHandler('crm_activity')->createAccess('case_transition', $actor));
    $case->save();
    $this->assertEquals(2, $this->activities()->getQuery()->accessCheck(FALSE)->count()->execute());
    $rows = $this->container->get('database')->select('crm_activity_case_transition', 'record')->fields('record')->execute()->fetchAll();
    $this->assertCount(2, $rows);
    foreach ($rows as $row) {
      /** @var \Drupal\crm_case\Entity\CaseActivity $log */
      $log = $this->entityTypeManager->getStorage('crm_case_activity')->load($row->log_id);
      $this->assertEquals($case->id(), $log->get('case_id')->target_id);
      $this->assertArrayHasKey($row->activity_id, $activities);
    }
  }

  /**
   * Tests both pre-save and post-save failures roll back and can be retried.
   */
  public function testFailedSaveAndRetry(): void {
    $actor = $this->createUser(['administer crm']);
    $workflow = $this->container->get('crm_case.workflow_manager');
    $database = $this->container->get('database');
    foreach (['before', 'after'] as $point) {
      $case = $this->caseEntity();
      $workflow->applyTransition($case, 'open', $actor);
      $this->container->get('state')->set('crm_activity_case_test.failure', $point);
      try {
        $case->save();
        $this->fail('The injected failure must abort the case save.');
      }
      catch (EntityStorageException $exception) {
        $this->assertStringContainsString('Injected failure', $exception->getMessage());
      }
      $this->container->get('state')->delete('crm_activity_case_test.failure');
      $this->assertSame('new', $database->select('crm_case', 'c')->fields('c', ['workflow_state'])->condition('id', $case->id())->execute()->fetchField());
      $this->assertEquals(0, $this->activities()->getQuery()->accessCheck(FALSE)->condition('case', $case->id())->count()->execute());
      $case->save();
      $this->assertEquals(1, $this->activities()->getQuery()->accessCheck(FALSE)->condition('case', $case->id())->count()->execute());
      $case->save();
      $this->assertEquals(1, $database->select('crm_activity_case_transition', 'r')->condition('case_id', $case->id())->countQuery()->execute()->fetchField());
    }
  }

  /**
   * Tests an outer rollback and a stale transition never publish false history.
   */
  public function testOuterRollbackAndStaleState(): void {
    $actor = $this->createUser(['administer crm']);
    $case = $this->caseEntity();
    $workflow = $this->container->get('crm_case.workflow_manager');
    $workflow->applyTransition($case, 'open', $actor);
    $database = $this->container->get('database');
    $transaction = $database->startTransaction();
    $case->save();
    $this->assertEquals(1, $this->activities()->getQuery()->accessCheck(FALSE)->count()->execute());
    $transaction->rollBack();
    $this->activities()->resetCache();
    $this->entityTypeManager->getStorage('crm_case')->resetCache();
    $this->assertEquals(0, $this->activities()->getQuery()->accessCheck(FALSE)->count()->execute());
    $case->save();
    $this->assertEquals(1, $this->activities()->getQuery()->accessCheck(FALSE)->count()->execute());

    $stale = $this->caseEntity();
    $workflow->applyTransition($stale, 'open', $actor);
    $database->update('crm_case')->fields(['workflow_state' => 'resolved'])->condition('id', $stale->id())->execute();
    try {
      $stale->save();
      $this->fail('Stale transitions must be rejected.');
    }
    catch (EntityStorageException $exception) {
      $this->assertStringContainsString('changed after its transition', $exception->getMessage());
    }
    $this->assertEquals(0, $this->activities()->getQuery()->accessCheck(FALSE)->condition('case', $stale->id())->count()->execute());
  }

  /**
   * Tests abandoned events and rolled-back logs cannot be replayed by guessing.
   */
  public function testAbandonedAndMissingLogs(): void {
    $actor = $this->createUser(['administer crm']);
    $workflow = $this->container->get('crm_case.workflow_manager');
    $case = $this->caseEntity();
    $workflow->applyTransition($case, 'open', $actor);
    $storage = $this->entityTypeManager->getStorage('crm_case');
    /** @var \Drupal\crm_case\Entity\CrmCaseInterface $fresh */
    $fresh = $storage->loadUnchanged($case->id());
    $fresh->set('label', 'Unrelated edit')->save();
    $this->assertEquals(0, $this->activities()->getQuery()->accessCheck(FALSE)->count()->execute());
    $workflow->applyTransition($fresh, 'open', $actor);
    $fresh->save();
    $this->assertEquals(1, $this->activities()->getQuery()->accessCheck(FALSE)->count()->execute());

    $another = $this->caseEntity();
    $database = $this->container->get('database');
    $transaction = $database->startTransaction();
    $workflow->applyTransition($another, 'open', $actor);
    $another->save();
    $transaction->rollBack();
    $storage->resetCache();
    try {
      $another->save();
      $this->fail('A log rolled back with its transaction cannot be reused.');
    }
    catch (EntityStorageException $exception) {
      $this->assertStringContainsString('log no longer exists', $exception->getMessage());
    }
    $this->assertEquals(0, $this->activities()->getQuery()->accessCheck(FALSE)->condition('case', $another->id())->count()->execute());
  }

}
