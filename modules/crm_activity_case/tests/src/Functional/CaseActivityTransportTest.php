<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity_case\Functional;

use Drupal\crm_activity\Entity\ActivityInterface;
use Drupal\Tests\crm_activity\Functional\ActivityTransportWriteTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests case-linked activities and transition records over HTTP.
 */
#[Group('crm_activity_case')]
#[RunTestsInSeparateProcesses]
class CaseActivityTransportTest extends ActivityTransportWriteTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['crm_activity_case', 'jsonapi_test_collection_count'];

  /**
   * Checks case access, case link validation, and transition protection.
   */
  public function testCaseTransport(): void {
    $client = $this->createContact('person', 'Support client');
    $private_owner = $this->createContact('organization', 'Partner organization');
    $this->container->get('entity_type.manager')->getStorage('crm_case_type')->create([
      'id' => 'support',
      'label' => 'Support',
    ])->save();
    $this->rebuildAll();
    $cases = $this->container->get('entity_type.manager')->getStorage('crm_case');
    $case = $cases->create(['bundle' => 'support', 'label' => 'Client request', 'contact_id' => $client->id()]);
    $case->save();
    $private_case = $cases->create([
      'bundle' => 'support',
      'label' => 'Partner request',
      'contact_id' => $client->id(),
      'owner' => $private_owner->id(),
    ]);
    $private_case->save();
    $linked = $this->createActivity([
      'case' => $case->id(),
      'source' => $client->id(),
      'targets' => [$client->id()],
      'assignees' => [$client->id()],
    ]);
    $hidden = $this->createActivity(['case' => $private_case->id(), 'targets' => [$client->id()]]);
    $transition = $this->createActivity([
      'type' => 'case_transition',
      'case' => $case->id(),
      'targets' => [$client->id()],
      'status' => 'case_recorded',
      'generated' => TRUE,
    ]);

    $permissions = ['view any crm activity', 'create crm activity', 'edit any crm activity', 'delete any crm activity'];
    $editor = $this->apiUser([
      ...$permissions, 'view crm case', 'view any person crm contact', 'view any crm contact label',
    ]);
    $admin = $this->apiUser([...$permissions, 'administer crm']);
    $collection = 'jsonapi/crm_activity/task';
    $individual = $collection . '/' . $linked->uuid();
    $hidden_path = $collection . '/' . $hidden->uuid();
    $include = ['include' => 'source,targets,assignees,case'];
    $list = $this->apiRequest($editor, 'GET', $collection, self::JSON_API, 200, $include + ['page' => ['limit' => 1]]);
    $this->assertSame([$linked->uuid()], array_column($list['data'], 'id'));
    $this->assertSame(1, (int) $list['meta']['count']);
    $this->assertArrayNotHasKey('next', $list['links']);
    $this->assertArrayNotHasKey('last', $list['links']);
    $this->assertEqualsCanonicalizing([$client->uuid(), $case->uuid()], array_column($list['included'], 'id'));
    $this->apiRequest($editor, 'GET', $hidden_path, self::JSON_API, 403, $include);
    $this->apiRequest($editor, 'GET', 'crm/activity/' . $hidden->id(), self::REST, 403);
    foreach (['/case', '/relationships/case'] as $suffix) {
      $response = $this->apiRequest($editor, 'GET', $individual . $suffix, self::JSON_API, 200);
      $this->assertSame($case->uuid(), $response['data']['id']);
      $this->apiRequest($editor, 'GET', $hidden_path . $suffix, self::JSON_API, 403);
    }
    $filter = ['filter' => ['case.id' => $case->uuid()]];
    $filtered = $this->apiRequest($editor, 'GET', $collection, self::JSON_API, 200, $filter);
    $this->assertSame([], $filtered['data']);
    $this->assertSame(0, (int) $filtered['meta']['count']);
    $filtered = $this->apiRequest($admin, 'GET', $collection, self::JSON_API, 200, $filter);
    $this->assertSame([$linked->uuid()], array_column($filtered['data'], 'id'));
    $this->assertSame(1, (int) $filtered['meta']['count']);

    foreach (['JSON:API' => self::JSON_API, 'REST' => self::REST] as $transport => $format) {
      $unlinked = $this->createActivity(['targets' => [$client->id()]]);
      $create = $format === self::REST ? 'entity/crm_activity' : $collection;
      $update = $format === self::REST ? 'crm/activity/' . $unlinked->id() : $collection . '/' . $unlinked->uuid();
      $attributes = ['subject' => $transport . ' case follow up', 'activity_date' => '2026-11-04T01:00:00+00:00'];
      $snapshot = $this->activitySnapshot();

      $document = $this->activityDocument($format, 'task', $attributes, [
        'targets' => [$client],
        'case' => $private_case,
      ]);
      $this->apiRequest($editor, 'POST', $create, $format, [403, 422], body: $document);
      $this->assertSame($snapshot, $this->activitySnapshot());
      $document = $this->activityDocument($format, 'task', ['subject' => 'Updated case follow up'], [
        'case' => $private_case,
      ], $unlinked->uuid());
      $this->apiRequest($editor, 'PATCH', $update, $format, [403, 422], body: $document);
      $this->assertSame($snapshot, $this->activitySnapshot());
      if ($format === self::JSON_API) {
        $this->apiRequest($editor, 'PATCH', $update . '/relationships/case', $format, [403, 422], body: $document['data']['relationships']['case']);
        $this->assertSame($snapshot, $this->activitySnapshot());
      }
      else {
        $document = $this->activityDocument($format, 'task', [], ['case' => $case], $linked->uuid());
        $this->apiRequest($editor, 'PATCH', 'crm/activity/' . $linked->id(), $format, 200, body: $document);
        $this->assertSame($snapshot, $this->activitySnapshot());
      }

      $transition_collection = 'jsonapi/crm_activity/case_transition';
      $transition_create = $format === self::REST ? $create : $transition_collection;
      $transition_update = $format === self::REST ? 'crm/activity/' . $transition->id() : $transition_collection . '/' . $transition->uuid();
      $document = $this->activityDocument($format, 'case_transition', $attributes, [
        'targets' => [$client],
        'case' => $case,
      ]);
      $update_document = $this->activityDocument(
        $format, 'case_transition', ['subject' => 'Edited record'], [], $transition->uuid(),
      );
      foreach ([$editor, $admin] as $account) {
        $this->apiRequest($account, 'GET', $transition_update, $format, 200);
        $this->apiRequest($account, 'POST', $transition_create, $format, 403, body: $document);
        $this->apiRequest($account, 'PATCH', $transition_update, $format, 403, body: $update_document);
        $this->apiRequest($account, 'DELETE', $transition_update, $format, 403);
        $this->assertSame($snapshot, $this->activitySnapshot());
      }

      $document = $this->activityDocument($format, 'task', $attributes, ['targets' => [$client], 'case' => $case]);
      $this->apiRequest($editor, 'POST', $create, $format, 201, body: $document);
      $created = $this->activityStorage()->loadByProperties(['subject' => $attributes['subject']]);
      $this->assertCount(1, $created);
      $activity = reset($created);
      $this->assertInstanceOf(ActivityInterface::class, $activity);
      $this->assertEquals($case->id(), $activity->get('case')->target_id);

      $document = $this->activityDocument($format, 'task', [], ['case' => $case], $unlinked->uuid());
      $this->apiRequest($editor, 'PATCH', $update, $format, 200, body: $document);
      $this->activityStorage()->resetCache([$unlinked->id()]);
      $activity = $this->activityStorage()->load($unlinked->id());
      $this->assertInstanceOf(ActivityInterface::class, $activity);
      $this->assertEquals($case->id(), $activity->get('case')->target_id);
    }
  }

}
