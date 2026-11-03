<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity_case\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests case Views and activity responses across users and grant revocation.
 */
#[Group('crm_activity_case')]
#[RunTestsInSeparateProcesses]
class CaseCacheTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['crm_activity_case', 'views', 'page_cache', 'dynamic_page_cache'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests identical permissions cannot reuse another user's case rows.
   */
  public function testGrantIsolation(): void {
    $manager = $this->container->get('entity_type.manager');
    $manager->getStorage('crm_case_type')->create(['id' => 'support', 'label' => 'Support'])->save();
    $manager->getStorage('view')->create([
      'id' => 'case_cache_test',
      'label' => 'Case cache test',
      'base_table' => 'crm_case',
      'base_field' => 'id',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_plugin' => 'default',
          'display_options' => [
            'access' => ['type' => 'perm', 'options' => ['perm' => 'view crm case']],
            'cache' => ['type' => 'tag'],
            'fields' => [
              'label' => [
                'id' => 'label',
                'table' => 'crm_case',
                'field' => 'label',
                'plugin_id' => 'field',
                'entity_type' => 'crm_case',
                'entity_field' => 'label',
              ],
            ],
          ],
        ],
        'page' => [
          'id' => 'page',
          'display_plugin' => 'page',
          'display_options' => ['path' => 'crm/test-case-cache'],
        ],
      ],
    ])->save();
    $this->container->get('router.builder')->rebuild();
    $records = [];
    foreach (['Alice', 'Bob'] as $name) {
      $user = $this->drupalCreateUser(['access crm', 'view crm case', 'view any crm activity']);
      $client = $manager->getStorage('crm_contact')->create([
        'type' => 'person',
        'full_name' => ['given' => $name, 'family' => 'Client'],
      ]);
      $client->save();
      $manager->getStorage('crm_user_contact_mapping')->create([
        'user' => $user->id(),
        'crm_contact' => $client->id(),
        'grant_view' => TRUE,
      ])->save();
      $case = $manager->getStorage('crm_case')->create([
        'bundle' => 'support',
        'label' => $name . ' private case',
        'contact_id' => $client->id(),
      ]);
      $case->save();
      $activity = $manager->getStorage('crm_activity')->create([
        'type' => 'task',
        'subject' => $name . ' private activity',
        'activity_date' => '2026-11-04T01:00:00',
        'targets' => [$client->id()],
        'case' => $case->id(),
      ]);
      $activity->save();
      $records[$name] = [$user, $client, $case, $activity];
    }
    foreach ($records as $name => [$user, $client, $case, $activity]) {
      $this->drupalLogin($user);
      $this->drupalGet('crm/test-case-cache');
      $this->assertSession()->statusCodeEquals(200);
      $this->assertSession()->pageTextContains($name . ' private case');
      $this->assertSession()->pageTextNotContains(($name === 'Alice' ? 'Bob' : 'Alice') . ' private case');
      $this->drupalGet('crm/activity/' . $activity->id());
      $this->assertSession()->statusCodeEquals(200);
      // Deliberately change grants without invalidating entity or View tags.
      $this->container->get('database')->update('crm_contact_access')
        ->fields(['grant_view' => 0])->condition('contact_id', $client->id())->execute();
      $this->drupalGet('crm/test-case-cache');
      $this->assertSession()->pageTextNotContains($name . ' private case');
      $this->drupalGet('crm/activity/' . $activity->id());
      $this->assertSession()->statusCodeEquals(403);
      $this->drupalGet('crm/case/' . $case->id() . '/activity');
      $this->assertSession()->statusCodeEquals(403);
    }
  }

}
