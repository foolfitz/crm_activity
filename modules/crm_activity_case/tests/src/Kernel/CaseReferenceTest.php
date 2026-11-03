<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity_case\Kernel;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\crm_activity_case\Hook\CaseReferenceRetention;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests activity case references, validation, and historical retention.
 */
#[Group('crm_activity_case')]
#[RunTestsInSeparateProcesses]
class CaseReferenceTest extends CaseKernelTestBase {

  /**
   * Tests case restrictions supplement participant access and survive revisions.
   */
  public function testReferences(): void {
    $case = $this->caseEntity();
    $hidden = $this->caseEntity(['contact_id' => $this->contact('organization')->id()]);
    $linked = $this->activity(['case' => $case->id()]);
    $linked->save();
    $private = $this->activity(['case' => $hidden->id()]);
    $private->save();
    $broken = $this->activity(['case' => 999999]);
    $broken->save();
    $standalone = $this->activity();
    $standalone->save();
    $user = $this->createUser(['view any crm activity', 'view any person crm contact', 'view crm case']);
    $this->container->get('current_user')->setAccount($user);
    $this->assertTrue($linked->access('view', $user));
    $this->assertFalse($private->access('view', $user));
    $this->assertFalse($broken->access('view', $user));
    $this->assertEqualsCanonicalizing([$linked->id(), $standalone->id()], array_values($this->activities()->getQuery()->accessCheck(TRUE)->execute()));
    $this->assertCount(0, $linked->validate());
    $this->assertGreaterThan(0, $private->validate()->count());
    $this->assertGreaterThan(0, $broken->validate()->count());
    $case->set('owner', $hidden->get('contact_id')->target_id);
    $this->assertGreaterThan(0, $case->validate()->count());
    $case->set('owner', NULL);

    $without_case = $this->createUser(['view any crm activity', 'view any crm contact']);
    $this->container->get('current_user')->setAccount($without_case);
    $this->assertFalse($linked->access('view', $without_case));
    $this->assertEquals([$standalone->id()], array_values($this->activities()->getQuery()->accessCheck(TRUE)->execute()));

    $retention = $this->container->get(CaseReferenceRetention::class);
    $this->assertNotEmpty($retention->validate('crm_activity_case'));
    $linked->setNewRevision(TRUE);
    $linked->set('case', NULL)->save();
    $this->assertTrue($retention->hasReferences((int) $case->id()));
    try {
      $case->delete();
      $this->fail('Historical activity references must prevent case deletion.');
    }
    catch (EntityStorageException $exception) {
      $this->assertStringContainsString('cannot be deleted', $exception->getMessage());
    }
    $this->activities()->delete([$linked, $private, $broken, $standalone]);
    $this->assertSame([], $retention->validate('crm_activity_case'));
    $case->delete();
    $this->assertNull($this->entityTypeManager->getStorage('crm_case')->load($case->id()));
  }

}
