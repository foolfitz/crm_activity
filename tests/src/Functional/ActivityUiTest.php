<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Exercises activity forms, contact timelines, and HTTP access boundaries.
 */
#[Group('crm_activity')]
#[RunTestsInSeparateProcesses]
class ActivityUiTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['crm_activity', 'block'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests CRUD without CRM Case, including forged participant references.
   */
  public function testActivityLifecycle(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('crm_case'));
    $this->drupalPlaceBlock('local_tasks_block');
    $this->drupalPlaceBlock('local_actions_block');
    $manager = $this->container->get('entity_type.manager');
    $person = $manager->getStorage('crm_contact')->create([
      'type' => 'person',
      'full_name' => ['given' => 'Alice', 'family' => 'Example'],
    ]);
    $person->save();
    $organization = $manager->getStorage('crm_contact')->create([
      'type' => 'organization',
      'name' => 'Private organization',
    ]);
    $organization->save();
    $user = $this->drupalCreateUser([
      'access crm', 'view any person crm contact', 'view any crm activity',
      'create crm activity', 'edit any crm activity', 'delete any crm activity',
    ]);
    $manager->getStorage('crm_user_contact_mapping')->create([
      'user' => $user->id(),
      'crm_contact' => $person->id(),
    ])->save();
    $this->drupalLogin($user);
    $this->drupalGet('crm/activity/add/task');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldValueEquals('source[0][target_id]', $person->label() . ' (' . $person->id() . ')');
    $edit = [
      'subject[0][value]' => 'Call the client',
      'activity_date[0][value][date]' => '2026-11-04',
      'activity_date[0][value][time]' => '09:00:00',
      'targets[0][target_id]' => $person->label() . ' (' . $person->id() . ')',
      'status' => 'scheduled',
      'duration[0][value]' => '15',
      'details[0][value]' => '<script>alert("private")</script>Call notes',
    ];
    $this->submitForm($edit, 'Save');
    $this->assertSession()->pageTextContains('Saved Call the client.');
    $this->assertSession()->pageTextContains('Alice Example');
    $this->assertSession()->responseNotContains('<script>alert("private")</script>');
    $ids = $manager->getStorage('crm_activity')->getQuery()->accessCheck(FALSE)->execute();
    $this->assertCount(1, $ids);
    $id = reset($ids);
    /** @var \Drupal\crm_activity\Entity\ActivityInterface $activity */
    $activity = $manager->getStorage('crm_activity')->load($id);
    $this->assertEquals($user->id(), $activity->get('uid')->target_id);
    $this->assertEquals($person->id(), $activity->get('source')->target_id);
    $this->drupalGet('crm/contact/' . $person->id());
    $this->assertSession()->linkExists('Activities');
    $this->clickLink('Activities');
    $this->assertSession()->pageTextContains('Call the client');
    $this->drupalGet('crm/activity/' . $id . '/edit');
    $this->submitForm(['targets[0][target_id]' => $organization->label() . ' (' . $organization->id() . ')'], 'Save');
    $this->assertSession()->pageTextContains('Select an existing contact you can view.');
    $this->drupalGet('crm/activity/' . $id . '/edit');
    $this->submitForm(['subject[0][value]' => 'Finished the call', 'status' => 'completed'], 'Save');
    $this->assertSession()->pageTextContains('Saved Finished the call.');

    $limited = $this->drupalCreateUser([
      'access crm', 'view any crm activity', 'create crm activity', 'view any crm contact label',
    ]);
    $this->drupalLogin($limited);
    $this->drupalGet('crm/activity/' . $id);
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('crm/activity');
    $this->assertSession()->pageTextNotContains('Finished the call');
    $this->drupalGet('crm/contact/' . $person->id() . '/activity');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('crm/activity/add/task');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldValueEquals('source[0][target_id]', '');
    $autocomplete = $this->assertSession()->fieldExists('targets[0][target_id]')->getAttribute('data-autocomplete-path');
    $this->assertNotNull($autocomplete);
    $this->drupalGet($autocomplete, ['query' => ['q' => 'Alice']]);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertJsonStringEqualsJsonString('[]', $this->getSession()->getPage()->getContent());
    $this->drupalLogin($user);
    $this->drupalGet('crm/activity/' . $id . '/delete');
    $this->submitForm([], 'Delete');
    $manager->getStorage('crm_activity')->resetCache();
    $this->assertNull($manager->getStorage('crm_activity')->load($id));
  }

  /**
   * Rejects unchanged edits with an unreadable optional assignee.
   */
  public function testEditWithRestrictedAssignee(): void {
    $this->container->get('module_installer')->install(['crm_activity_participant_test']);
    $manager = $this->container->get('entity_type.manager');
    $contacts = $manager->getStorage('crm_contact');
    $target = $contacts->create([
      'type' => 'person',
      'full_name' => ['given' => 'Activity', 'family' => 'Target'],
    ]);
    $target->save();
    $assignee = $contacts->create(['type' => 'organization', 'name' => 'Private assignee']);
    $assignee->save();
    $activities = $manager->getStorage('crm_activity');
    $activity = $activities->create([
      'type' => 'task',
      'subject' => 'Assigned activity',
      'activity_date' => '2026-11-04T09:00:00',
      'status' => 'scheduled',
      'targets' => [$target->id()],
      'assignees' => [$assignee->id()],
    ]);
    $activity->save();
    $editor = $this->drupalCreateUser([
      'access crm', 'view any person crm contact', 'edit any crm activity',
      'edit records with restricted contacts for testing',
    ]);
    $this->assertFalse($assignee->access('view', $editor));
    $this->drupalLogin($editor);
    $this->drupalGet($activity->toUrl('edit-form'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseNotContains('Private assignee');
    $this->submitForm([], 'Save');

    $activities->resetCache([$activity->id()]);
    /** @var \Drupal\crm_activity\Entity\ActivityInterface $saved */
    $saved = $activities->load($activity->id());
    $this->assertEquals($assignee->id(), $saved->get('assignees')->target_id);
    $this->assertSession()->pageTextContains('Select an existing contact you can view.');
    $this->assertSession()->fieldValueEquals('assignees[0][target_id]', '- Restricted access - (' . $assignee->id() . ')');
  }

  /**
   * Tests classification forms and field UI integration.
   */
  public function testClassificationForms(): void {
    $this->container->get('module_installer')->install(['field_ui']);
    $this->drupalPlaceBlock('local_tasks_block');
    $this->drupalLogin($this->drupalCreateUser(['administer crm activity', 'administer crm_activity fields']));
    foreach (['activity-types' => 'visit', 'activity-statuses' => 'waiting', 'activity-media' => 'video'] as $path => $id) {
      $this->drupalGet('admin/structure/crm/' . $path . '/add');
      $edit = ['label' => ucfirst($id), 'id' => $id, 'description' => 'Custom setting'];
      if ($id === 'waiting') {
        $edit['category'] = 'incomplete';
      }
      $this->submitForm($edit, 'Save');
      $this->assertSession()->pageTextContains('Saved ' . ucfirst($id));
    }
    $this->drupalGet('admin/structure/crm/activity-types/visit');
    $this->assertSession()->linkExists('Manage fields');
    $this->drupalGet('admin/structure/crm/activity-statuses/waiting/delete');
    $this->submitForm([], 'Delete');
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Tests CRM administrator routes and contact tabs with Navigation enabled.
   */
  public function testNavigationAndAdminRoutes(): void {
    $this->container->get('module_installer')->install(['navigation']);
    $this->drupalPlaceBlock('local_tasks_block');
    $this->drupalLogin($this->drupalCreateUser(['access navigation', 'administer crm']));
    $person = $this->container->get('entity_type.manager')->getStorage('crm_contact')->create([
      'type' => 'person',
      'full_name' => ['given' => 'Navigation', 'family' => 'Example'],
    ]);
    $person->save();
    foreach (['activity-types', 'activity-statuses', 'activity-media'] as $path) {
      $this->drupalGet('admin/structure/crm/' . $path);
      $this->assertSession()->statusCodeEquals(200);
    }
    $this->drupalGet('crm/contact/' . $person->id() . '/activity');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', '.admin-toolbar');
    $this->assertSession()->linkByHrefExists('/crm/activity');
    $this->assertSession()->elementExists('css', 'a[data-drupal-link-system-path="crm/contact/' . $person->id() . '/activity"]');
  }

}
