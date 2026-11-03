<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Kernel;

use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Runs the real Views SQL query with categories and contact assignments.
 */
#[Group('crm_activity')]
#[RunTestsInSeparateProcesses]
class ActivityViewsTest extends ActivityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['views'];

  /**
   * Tests custom incomplete statuses, missing mappings, and access filtering.
   */
  public function testMyOpenActivities(): void {
    $this->installConfig(['views']);
    $this->assertNotNull($this->entityTypeManager->getStorage('view')->load('crm_activity_my_open'));
    $this->entityTypeManager->getStorage('crm_activity_status')->create([
      'id' => 'waiting',
      'label' => 'Waiting',
      'category' => 'incomplete',
    ])->save();
    $person = $this->contact();
    $other = $this->contact();
    $organization = $this->contact('organization');
    $user = $this->createUser(['view any crm activity', 'view any person crm contact']);
    $unmapped = $this->createUser(['view any crm activity', 'view any person crm contact']);
    $mapping = $this->entityTypeManager->getStorage('crm_user_contact_mapping')->create([
      'user' => $user->id(),
      'crm_contact' => $person->id(),
    ]);
    $mapping->save();
    $expected = [];
    foreach (['scheduled', 'waiting', 'completed', 'cancelled'] as $status) {
      $activity = $this->activity([
        'status' => $status,
        'targets' => [$person->id(), $other->id()],
        'assignees' => [$person->id(), $other->id()],
      ]);
      $activity->save();
      if (in_array($status, ['scheduled', 'waiting'], TRUE)) {
        $expected[] = (int) $activity->id();
      }
    }
    $this->activity(['targets' => [$organization->id()], 'assignees' => [$person->id()]])->save();
    $this->activity(['targets' => [$person->id()], 'assignees' => [$other->id()]])->save();
    $this->setCurrentUser($user);
    $this->assertViewIds($expected);
    $this->setCurrentUser($unmapped);
    $this->assertViewIds([]);
    $this->setCurrentUser($user);
    $this->assertViewIds($expected);
    $mapping->delete();
    $this->assertViewIds([]);
  }

  /**
   * Checks the SQL result and the pager's count.
   */
  protected function assertViewIds(array $expected): void {
    $view = Views::getView('crm_activity_my_open');
    $view->setDisplay('page');
    $view->execute();
    $ids = array_map(static fn($row) => (int) $row->_entity->id(), $view->result);
    $this->assertSame($expected, $ids);
    $this->assertSame(count($expected), (int) $view->total_rows);
    $view->destroy();
  }

}
