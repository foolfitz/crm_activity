<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity_case\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Exercises real case forms, activity timelines, and HTTP access boundaries.
 */
#[Group('crm_activity_case')]
#[RunTestsInSeparateProcesses]
class CaseActivityUiTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['crm_activity_case', 'block'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests case linking, timeline access, and transition records through forms.
   */
  public function testCaseFormsAndTimeline(): void {
    $this->drupalPlaceBlock('local_tasks_block');
    $manager = $this->container->get('entity_type.manager');
    $manager->getStorage('crm_case_type')->create(['id' => 'support', 'label' => 'Support'])->save();
    $client = $manager->getStorage('crm_contact')->create([
      'type' => 'person',
      'full_name' => ['given' => 'Case', 'family' => 'Client'],
    ]);
    $client->save();
    $private = $manager->getStorage('crm_contact')->create(['type' => 'organization', 'name' => 'Hidden client']);
    $private->save();
    $hidden = $manager->getStorage('crm_case')->create([
      'bundle' => 'support',
      'label' => 'Hidden case',
      'contact_id' => $private->id(),
    ]);
    $hidden->save();
    $user = $this->drupalCreateUser([
      'access crm', 'view any person crm contact', 'view any crm activity',
      'create crm activity', 'edit any crm activity', 'view crm case', 'create crm case',
      'edit crm case', 'use crm_case_default transition open',
    ]);
    $this->drupalLogin($user);
    $this->drupalGet('crm/case/add/support');
    $this->submitForm([
      'label[0][value]' => 'Visible support case',
      'contact_id[0][target_id]' => $client->label() . ' (' . $client->id() . ')',
    ], 'Save');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Visible support case');
    $ids = $manager->getStorage('crm_case')->getQuery()->accessCheck(FALSE)->condition('label', 'Visible support case')->execute();
    $this->assertCount(1, $ids);
    $case_id = reset($ids);
    $this->assertSession()->linkExists('Activities');
    $this->clickLink('Activities');
    $this->assertSession()->statusCodeEquals(200);
    $this->drupalGet('crm/activity/add/task');
    $edit = [
      'subject[0][value]' => 'Discuss support request',
      'activity_date[0][value][date]' => '2026-11-04',
      'activity_date[0][value][time]' => '10:00:00',
      'targets[0][target_id]' => $client->label() . ' (' . $client->id() . ')',
      'case[0][target_id]' => 'Hidden case (' . $hidden->id() . ')',
    ];
    $this->submitForm($edit, 'Save');
    $this->assertSession()->pageTextContains('Select an existing record you can view.');
    $edit['case[0][target_id]'] = 'Visible support case (' . $case_id . ')';
    $this->submitForm($edit, 'Save');
    $this->assertSession()->pageTextContains('Saved Discuss support request.');
    $this->drupalGet('crm/case/' . $case_id . '/activity');
    $this->assertSession()->pageTextContains('Discuss support request');
    $this->drupalGet('crm/case/' . $hidden->id() . '/activity');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('admin/content/crm/case');
    $this->assertSession()->pageTextNotContains('Hidden case');
    $this->assertSession()->pageTextContains('Total cases: 1');

    $this->drupalGet('crm/case/' . $case_id . '/edit');
    $this->assertSession()->fieldValueEquals('contact_id[0][target_id]', $client->label() . ' (' . $client->id() . ')');
    $this->submitForm(['owner[0][target_id]' => 'Hidden client (' . $private->id() . ')'], 'Save');
    $this->assertSession()->pageTextContains('Select an existing record you can view.');
    $this->drupalGet('crm/case/' . $case_id . '/edit');
    $this->submitForm(['workflow_state' => 'open'], 'Save');
    $this->assertSession()->statusCodeEquals(200);
    $manager->getStorage('crm_case')->resetCache();
    /** @var \Drupal\crm_case\Entity\CrmCaseInterface $saved_case */
    $saved_case = $manager->getStorage('crm_case')->load($case_id);
    $this->assertSame('open', $saved_case->getWorkflowState());
    $records = $manager->getStorage('crm_activity')->getQuery()->accessCheck(FALSE)->condition('type', 'case_transition')->execute();
    $this->assertCount(1, $records);
    $this->drupalGet('crm/case/' . $case_id . '/activity');
    $this->assertSession()->pageTextContains('Case transition: new → open');
    $this->drupalGet('crm/activity/' . reset($records) . '/edit');
    $this->assertSession()->statusCodeEquals(403);
    $this->container->get('module_installer')->install(['navigation']);
    $this->drupalLogin($this->drupalCreateUser(['administer crm', 'access navigation']));
    $this->drupalGet('crm/case/' . $case_id . '/activity');
    $this->assertSession()->elementExists('css', '.admin-toolbar');
    $this->assertSession()->linkExists('Activities');
    $this->assertSession()->linkExists('View');
    $this->drupalGet('crm/case/' . $case_id . '/revision');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Rejects unchanged edits with an unreadable case owner.
   */
  public function testEditWithRestrictedOwner(): void {
    $this->container->get('module_installer')->install(['crm_activity_participant_test']);
    $manager = $this->container->get('entity_type.manager');
    $manager->getStorage('crm_case_type')->create(['id' => 'support', 'label' => 'Support'])->save();
    $contacts = $manager->getStorage('crm_contact');
    $client = $contacts->create([
      'type' => 'person',
      'full_name' => ['given' => 'Case', 'family' => 'Client'],
    ]);
    $client->save();
    $owner = $contacts->create(['type' => 'organization', 'name' => 'Private owner']);
    $owner->save();
    $cases = $manager->getStorage('crm_case');
    $case = $cases->create([
      'bundle' => 'support',
      'label' => 'Owned support case',
      'contact_id' => $client->id(),
      'owner' => $owner->id(),
    ]);
    $case->save();
    $editor = $this->drupalCreateUser([
      'access crm', 'view any person crm contact', 'view crm case', 'edit crm case',
      'edit records with restricted contacts for testing',
    ]);
    $this->assertFalse($owner->access('view', $editor));
    $this->drupalLogin($editor);
    $this->drupalGet($case->toUrl('edit-form'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseNotContains('Private owner');
    $this->submitForm([], 'Save');

    $cases->resetCache([$case->id()]);
    /** @var \Drupal\crm_case\Entity\CrmCaseInterface $saved */
    $saved = $cases->load($case->id());
    $this->assertEquals($owner->id(), $saved->get('owner')->target_id);
    $this->assertSession()->pageTextContains('Select an existing record you can view.');
    $this->assertSession()->fieldValueEquals('owner[0][target_id]', '- Restricted access - (' . $owner->id() . ')');
  }

}
