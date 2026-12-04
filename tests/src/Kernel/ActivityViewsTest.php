<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Kernel;

use Drupal\Core\Database\Database;
use Drupal\views\Views;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field\Entity\FieldConfig;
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
   * Protects activity fields in Views whose base entity is a contact.
   */
  public function testActivityRelationshipAccess(): void {
    FieldStorageConfig::create([
      'entity_type' => 'crm_contact',
      'field_name' => 'field_activity_link',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'crm_activity'],
    ])->save();
    FieldConfig::create([
      'entity_type' => 'crm_contact',
      'bundle' => 'person',
      'field_name' => 'field_activity_link',
      'label' => 'Activity',
    ])->save();
    $visible = $this->activity();
    $visible->save();
    $hidden = $this->activity(['targets' => [$this->contact('organization')->id()]]);
    $hidden->save();
    $expected = [];
    foreach ([$visible, $hidden] as $activity) {
      $contact = $this->contact();
      $contact->set('field_activity_link', $activity->id())->save();
      if ($activity === $visible) {
        $expected[] = (int) $contact->id();
      }
    }
    $this->setCurrentUser($this->createUser(['view any crm activity', 'view any person crm contact']));
    /** @var \Drupal\views\ViewEntityInterface $definition */
    $definition = $this->entityTypeManager->getStorage('view')->create([
      'id' => 'contact_activity_relationship',
      'label' => 'Contact activity relationship',
      'base_table' => 'crm_contact',
      'base_field' => 'id',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_plugin' => 'default',
          'display_options' => [
            'relationships' => [
              'field_activity_link' => [
                'id' => 'field_activity_link',
                'table' => 'crm_contact__field_activity_link',
                'field' => 'field_activity_link',
                'plugin_id' => 'standard',
                'required' => TRUE,
              ],
            ],
            'fields' => [
              'subject' => [
                'id' => 'subject',
                'table' => 'crm_activity',
                'field' => 'subject',
                'plugin_id' => 'field',
                'entity_type' => 'crm_activity',
                'entity_field' => 'subject',
                'relationship' => 'field_activity_link',
              ],
            ],
            'cache' => ['type' => 'tag'],
          ],
        ],
      ],
    ]);
    $definition->save();
    $view = $definition->getExecutable();
    $view->execute();
    $ids = array_map(static fn($row) => (int) $row->_entity->id(), $view->result);
    $this->assertSame($expected, $ids);
    $this->assertSame('none', $view->display_handler->getOption('cache')['type']);
  }

  /**
   * Preserves unmatched contacts in an optional activity relationship.
   */
  public function testOptionalActivityRelationshipAccess(): void {
    $unmatched = $this->contact();
    $visible = $this->contact();
    $hidden_only = $this->contact();
    $private_target = $this->contact('organization');
    $this->activity([
      'subject' => 'Visible task',
      'source' => $visible->id(),
      'targets' => [$visible->id()],
    ])->save();
    $this->activity([
      'type' => 'meeting',
      'subject' => 'Visible meeting',
      'source' => $visible->id(),
      'targets' => [$visible->id()],
    ])->save();
    foreach ([$visible, $hidden_only] as $contact) {
      $this->activity([
        'subject' => 'Hidden task',
        'source' => $contact->id(),
        'targets' => [$private_target->id()],
      ])->save();
    }

    $contact_ids = [$unmatched->id(), $visible->id(), $hidden_only->id()];
    $unmatched_row = [(int) $unmatched->id(), NULL];
    $task_row = [(int) $visible->id(), 'Visible task'];
    $meeting_row = [(int) $visible->id(), 'Visible meeting'];
    foreach ([
      'view any crm activity' => [$unmatched_row, $task_row, $meeting_row],
      'view any task crm activity' => [$unmatched_row, $task_row],
      '' => [$unmatched_row],
    ] as $permission => $expected) {
      $permissions = ['view any person crm contact'];
      if ($permission !== '') {
        $permissions[] = $permission;
      }
      $this->setCurrentUser($this->createUser($permissions));
      foreach (['LEFT', 'LEFT OUTER'] as $join_type) {
        $query = Database::getConnection()->select('crm_contact', 'contact');
        $query->addJoin($join_type, 'crm_activity', 'activity', 'activity.source = contact.id');
        $query->addTag('crm_activity_access');
        $query->fields('contact', ['id'])->fields('activity', ['subject']);
        $query->condition('contact.id', $contact_ids, 'IN');
        $query->orderBy('contact.id')->orderBy('activity.id');
        $rows = $query->execute()->fetchAll();
        // Existing matches with only hidden activities are filtered out.
        $this->assertSame($expected, array_map(static fn ($row): array => [(int) $row->id, $row->subject], $rows));
      }
    }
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
