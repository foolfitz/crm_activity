<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Functional;

use Drupal\crm_activity\Entity\ActivityInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests Activity writes through the core HTTP transports.
 */
#[Group('crm_activity')]
#[RunTestsInSeparateProcesses]
class ActivityTransportWriteTest extends ActivityTransportWriteTestBase {

  /**
   * Checks participant validation, immutable fields, and valid writes.
   */
  public function testActivityWrites(): void {
    $client = $this->createContact('person', 'Scheduling client');
    $assignee = $this->createContact('person', 'Scheduling coordinator');
    $organization = $this->createContact('organization', 'External office');
    $reader = $this->apiUser(['view any person crm contact', 'view any crm activity']);
    $editor = $this->apiUser([
      'view any person crm contact', 'view any crm contact label', 'view any crm activity',
      'create crm activity', 'edit any crm activity',
    ]);
    $existing = $this->createActivity(['targets' => [$client->id()]]);
    $existing->setNewRevision(TRUE);
    $existing->set('subject', 'Current plan')->save();

    foreach (['JSON:API' => self::JSON_API, 'REST' => self::REST] as $transport => $format) {
      $collection = $format === self::REST ? 'entity/crm_activity' : 'jsonapi/crm_activity/task';
      $individual = $format === self::REST ? 'crm/activity/' . $existing->id() : $collection . '/' . $existing->uuid();
      $attributes = ['subject' => $transport . ' task', 'activity_date' => '2026-11-04T01:00:00+00:00'];
      $references = ['source' => $client, 'targets' => [$client], 'assignees' => [$assignee]];
      $snapshot = $this->activitySnapshot();

      $this->apiRequest($reader, 'POST', $collection, $format, 403, body: $this->activityDocument($format, 'task', $attributes, $references));
      $this->apiRequest($reader, 'PATCH', $individual, $format, 403, body: $this->activityDocument($format, 'task', ['subject' => 'New plan'], [], $existing->uuid()));
      $this->assertSame($snapshot, $this->activitySnapshot());

      foreach (['source' => $organization, 'targets' => [$client, $organization], 'assignees' => [$organization]] as $field => $reference) {
        $document = $this->activityDocument($format, 'task', $attributes, [$field => $reference] + $references);
        $this->apiRequest($editor, 'POST', $collection, $format, [403, 422], body: $document);
        $this->assertSame($snapshot, $this->activitySnapshot(), "$transport POST with an unreadable $field");
        $document = $this->activityDocument($format, 'task', ['subject' => 'New plan'], [$field => $reference], $existing->uuid());
        $this->apiRequest($editor, 'PATCH', $individual, $format, [403, 422], body: $document);
        $this->assertSame($snapshot, $this->activitySnapshot(), "$transport PATCH with an unreadable $field");
      }

      $document = $this->activityDocument($format, 'task', ['generated' => TRUE] + $attributes, $references);
      $this->apiRequest($editor, 'POST', $collection, $format, 403, body: $document);
      $document = $this->activityDocument($format, 'task', ['generated' => TRUE], [], $existing->uuid());
      $this->apiRequest($editor, 'PATCH', $individual, $format, 403, body: $document);
      $document = $this->activityDocument($format, 'task', $attributes, ['uid' => $reader] + $references);
      $this->apiRequest($editor, 'POST', $collection, $format, 403, body: $document);
      $document = $this->activityDocument($format, 'task', [], ['uid' => $reader], $existing->uuid());
      $this->apiRequest($editor, 'PATCH', $individual, $format, 403, body: $document);
      $this->assertSame($snapshot, $this->activitySnapshot());

      if ($format === self::REST) {
        $document = $this->activityDocument($format, 'task', ['subject' => 'Current plan'], ['targets' => [$client]], $existing->uuid());
        $this->apiRequest($editor, 'PATCH', $individual, $format, 200, body: $document);
        $this->assertSame($snapshot, $this->activitySnapshot(), 'An unchanged REST document did not enter storage.');
      }

      $document = $this->activityDocument($format, 'task', $attributes, $references);
      $this->apiRequest($editor, 'POST', $collection, $format, 201, body: $document);
      $storage = $this->activityStorage();
      $created = $storage->loadByProperties(['subject' => $attributes['subject']]);
      $this->assertCount(1, $created);
      $activity = reset($created);
      $this->assertInstanceOf(ActivityInterface::class, $activity);
      $this->assertEquals($editor->id(), $activity->get('uid')->target_id);
      $this->assertFalse((bool) $activity->get('generated')->value);
      $this->assertEquals($client->id(), $activity->get('source')->target_id);

      $individual = $format === self::REST ? 'crm/activity/' . $activity->id() : $collection . '/' . $activity->uuid();
      $document = $this->activityDocument($format, 'task', ['subject' => 'Updated plan'], ['targets' => [$assignee]], $activity->uuid());
      $this->apiRequest($editor, 'PATCH', $individual, $format, 200, body: $document);
      $storage->resetCache([$activity->id()]);
      $activity = $storage->load($activity->id());
      $this->assertInstanceOf(ActivityInterface::class, $activity);
      $this->assertSame('Updated plan', $activity->label());
      $this->assertEquals($assignee->id(), $activity->get('targets')->target_id);
      $this->assertEquals($editor->id(), $activity->get('uid')->target_id);
      $this->assertSame($snapshot['saves'] + 2, $this->activitySnapshot()['saves']);
    }
  }

}
