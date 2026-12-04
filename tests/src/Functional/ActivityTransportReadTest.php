<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Functional;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests Activity read access through the core HTTP transports.
 */
#[Group('crm_activity')]
#[RunTestsInSeparateProcesses]
class ActivityTransportReadTest extends ActivityTransportTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['jsonapi_test_collection_count'];

  /**
   * Checks individual, collection, and relationship reads for each role.
   */
  public function testReadAccess(): void {
    $person = $this->createContact('person', 'Scheduling client');
    $assignee = $this->createContact('person', 'Scheduling coordinator');
    $organization = $this->createContact('organization', 'External office');
    $task = $this->createActivity([
      'source' => $person->id(),
      'targets' => [$person->id()],
      'assignees' => [$assignee->id()],
    ]);
    $mixed = $this->createActivity([
      'source' => $person->id(),
      'targets' => [$person->id(), $organization->id()],
    ]);
    $meeting = $this->createActivity(['type' => 'meeting', 'targets' => [$person->id()]]);

    $activity_view = 'view any crm activity';
    $contact_view = 'view any crm contact';
    $roles = [
      [[], []],
      [[$activity_view], []],
      [[$contact_view], []],
      [[$activity_view, 'view any person crm contact'], [$task, $meeting]],
      [[$activity_view, $contact_view], [$task, $mixed, $meeting]],
      [['view any task crm activity', $contact_view], [$task, $mixed]],
      [['administer crm'], [$task, $mixed, $meeting]],
      [[$activity_view, 'view any crm contact label'], []],
    ];
    foreach ($roles as [$permissions, $visible]) {
      $account = $this->apiUser($permissions);
      foreach ([$task, $mixed, $meeting] as $activity) {
        $status = in_array($activity, $visible, TRUE) ? 200 : 403;
        $path = 'jsonapi/crm_activity/' . $activity->bundle() . '/' . $activity->uuid();
        $this->apiRequest($account, 'GET', $path, self::JSON_API, $status);
        $this->apiRequest($account, 'GET', 'crm/activity/' . $activity->id(), self::REST, $status);
      }
      $expected = [];
      foreach ($visible as $activity) {
        if ($activity->bundle() === 'task') {
          $expected[] = $activity->uuid();
        }
      }
      $collection = $this->apiRequest($account, 'GET', 'jsonapi/crm_activity/task', self::JSON_API, 200, [
        'include' => 'source,targets,assignees',
        'page' => ['limit' => 1],
        'sort' => 'drupal_internal__id',
      ]);
      $this->assertSame(count($expected), (int) $collection['meta']['count']);
      $this->assertSame(array_slice($expected, 0, 1), array_column($collection['data'], 'id'));
      $this->assertSame(count($expected) > 1, isset($collection['links']['next']));
      $this->assertSame(count($expected) > 1, isset($collection['links']['last']));
      $this->assertEqualsCanonicalizing($expected === [] ? [] : [$person->uuid(), $assignee->uuid()], array_column($collection['included'] ?? [], 'id'));
    }

    $reader = $this->apiUser([$activity_view, 'view any person crm contact']);
    $path = 'jsonapi/crm_activity/task/' . $task->uuid();
    $individual = $this->apiRequest($reader, 'GET', $path, self::JSON_API, 200, ['include' => 'source,targets,assignees']);
    $this->assertEqualsCanonicalizing([$person->uuid(), $assignee->uuid()], array_column($individual['included'], 'id'));
    foreach (['/targets', '/relationships/targets'] as $suffix) {
      $related = $this->apiRequest($reader, 'GET', $path . $suffix, self::JSON_API, 200);
      $this->assertSame([$person->uuid()], array_column($related['data'], 'id'));
      $this->apiRequest($reader, 'GET', 'jsonapi/crm_activity/task/' . $mixed->uuid() . $suffix, self::JSON_API, 403);
    }

    // Core's filter guard grants these resource types to CRM administrators.
    $admin = $this->apiUser(['administer crm']);
    $filters = ['targets.id' => $person->uuid(), 'targets.name' => $person->label(), 'source.id' => $person->uuid()];
    foreach ($filters as $field => $value) {
      $filtered = $this->apiRequest($reader, 'GET', 'jsonapi/crm_activity/task', self::JSON_API, 200, ['filter' => [$field => $value]]);
      $this->assertSame([], $filtered['data']);
      $this->assertSame(0, (int) $filtered['meta']['count']);
      $filtered = $this->apiRequest($admin, 'GET', 'jsonapi/crm_activity/task', self::JSON_API, 200, ['filter' => [$field => $value]]);
      $this->assertEqualsCanonicalizing([$task->uuid(), $mixed->uuid()], array_column($filtered['data'], 'id'));
      $this->assertSame(2, (int) $filtered['meta']['count']);
    }

    $query = ['filter' => ['name' => $person->label()]];
    $contact_collection = $this->apiRequest($reader, 'GET', 'jsonapi/crm_contact/person', self::JSON_API, 200, $query);
    $this->assertSame([], $contact_collection['data']);
    $contact_collection = $this->apiRequest($admin, 'GET', 'jsonapi/crm_contact/person', self::JSON_API, 200, $query);
    $this->assertSame([$person->uuid()], array_column($contact_collection['data'], 'id'));

    $mapped_reader = $this->apiUser([$activity_view, 'view mapped crm contact']);
    $path = 'jsonapi/crm_activity/meeting';
    $this->assertSame([], $this->apiRequest($mapped_reader, 'GET', $path, self::JSON_API, 200)['data']);
    $mapping = $this->container->get('entity_type.manager')->getStorage('crm_user_contact_mapping')->create([
      'user' => $mapped_reader->id(),
      'crm_contact' => $person->id(),
    ]);
    $mapping->save();
    $this->assertSame([$meeting->uuid()], array_column($this->apiRequest($mapped_reader, 'GET', $path, self::JSON_API, 200)['data'], 'id'));
    $mapping->delete();
    $this->assertSame([], $this->apiRequest($mapped_reader, 'GET', $path, self::JSON_API, 200)['data']);
  }

}
