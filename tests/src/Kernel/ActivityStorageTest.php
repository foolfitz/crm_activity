<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Kernel;

use Drupal\Core\Entity\EntityStorageException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests persistence, revisions, and classification reference protection.
 */
#[Group('crm_activity')]
#[RunTestsInSeparateProcesses]
class ActivityStorageTest extends ActivityKernelTestBase {

  /**
   * Tests fields, opt-in revisions, and historical classification references.
   */
  public function testStorageAndRevisions(): void {
    $activity = $this->activity([
      'source' => $this->contact()->id(),
      'assignees' => [$this->contact()->id(), $this->contact()->id()],
      'medium' => 'phone',
      'duration' => 0,
    ]);
    $activity->save();
    $id = $activity->id();
    $revision = $activity->getRevisionId();
    $activity->set('subject', 'Called back')->save();
    $this->assertSame($revision, $activity->getRevisionId());
    $activity->setNewRevision(TRUE);
    $activity->set('medium', 'email')->save();
    $this->assertNotEquals($revision, $activity->getRevisionId());
    $this->activities()->resetCache();
    /** @var \Drupal\crm_activity\Entity\ActivityInterface $loaded */
    $loaded = $this->activities()->load($id);
    $this->assertEquals(0, $loaded->get('duration')->value);
    $this->assertSame('2026-11-04T01:00:00', $loaded->get('activity_date')->value);
    $this->assertCount(2, $loaded->get('assignees'));
    /** @var \Drupal\crm_activity\Entity\ActivityInterface $historical */
    $historical = $this->activities()->loadRevision($revision);
    $this->assertSame('phone', $historical->get('medium')->target_id);
    /** @var \Drupal\crm_activity\Entity\ActivityMedium $medium */
    $medium = $this->entityTypeManager->getStorage('crm_activity_medium')->load('phone');
    $this->assertTrue($medium->isUsed());
    $this->expectException(EntityStorageException::class);
    $medium->delete();
  }

  /**
   * Tests required fields, numeric ranges, and unused classification deletion.
   */
  public function testValidationAndDeletion(): void {
    $this->setCurrentUser($this->createUser(['administer crm']));
    $activity = $this->activity(['subject' => '', 'targets' => [], 'activity_date' => NULL, 'duration' => -1]);
    $paths = [];
    foreach ($activity->validate() as $violation) {
      $paths[] = explode('.', $violation->getPropertyPath())[0];
    }
    foreach (['subject', 'targets', 'activity_date', 'duration'] as $field) {
      $this->assertContains($field, $paths);
    }
    /** @var \Drupal\crm_activity\Entity\ActivityMedium $medium */
    $medium = $this->entityTypeManager->getStorage('crm_activity_medium')->load('fax');
    $this->assertFalse($medium->isUsed());
    $medium->delete();
    $this->assertNull($this->entityTypeManager->getStorage('crm_activity_medium')->load('fax'));
  }

}
