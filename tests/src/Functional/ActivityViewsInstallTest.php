<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests both installation orders and clean module uninstallation.
 */
#[Group('crm_activity')]
#[RunTestsInSeparateProcesses]
class ActivityViewsInstallTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests optional Views configuration before and after Activity installation.
   */
  public function testInstallOrders(): void {
    $installer = $this->container->get('module_installer');
    $installer->install(['views']);
    $installer->install(['crm_activity']);
    $this->assertViewInstalled();
    $installer->uninstall(['crm_activity']);
    $this->assertTrue($this->config('views.view.crm_activity_my_open')->isNew());
    $installer->uninstall(['views']);
    $installer->install(['crm_activity']);
    $this->assertTrue($this->config('views.view.crm_activity_my_open')->isNew());
    $installer->install(['views']);
    $this->assertViewInstalled();
    $this->drupalLogin($this->drupalCreateUser(['view any crm activity']));
    $this->drupalGet('crm/activity/my-open');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('My open activities');
    $manager = $this->container->get('entity_type.manager');
    $users = [];
    foreach (['Alice', 'Bob'] as $name) {
      $user = $this->drupalCreateUser(['view any crm activity', 'view any crm contact']);
      $users[$name] = $user;
      $contact = $manager->getStorage('crm_contact')->create([
        'type' => 'person',
        'full_name' => ['given' => $name, 'family' => 'Example'],
      ]);
      $contact->save();
      $manager->getStorage('crm_user_contact_mapping')->create([
        'user' => $user->id(),
        'crm_contact' => $contact->id(),
      ])->save();
      $manager->getStorage('crm_activity')->create([
        'type' => 'task',
        'subject' => $name . ' private task',
        'activity_date' => '2026-11-04T01:00:00',
        'targets' => [$contact->id()],
        'assignees' => [$contact->id()],
      ])->save();
    }
    // A site builder's cache setting must not cache permission-sensitive rows.
    /** @var \Drupal\views\ViewEntityInterface $view */
    $view = $manager->getStorage('view')->load('crm_activity_my_open');
    $display = $view->get('display');
    $display['default']['display_options']['cache'] = ['type' => 'tag', 'options' => []];
    $view->set('display', $display)->save();
    foreach ($users as $name => $user) {
      $this->drupalLogin($user);
      $this->drupalGet('crm/activity/my-open');
      $this->assertSession()->statusCodeEquals(200);
      $this->assertSession()->pageTextContains($name . ' private task');
      $other = $name === 'Alice' ? 'Bob' : 'Alice';
      $this->assertSession()->pageTextNotContains($other . ' private task');
    }

  }

  /**
   * Checks that the optional View is enabled with query rewriting intact.
   */
  protected function assertViewInstalled(): void {
    $config = $this->config('views.view.crm_activity_my_open');
    $this->assertFalse($config->isNew());
    $this->assertTrue($config->get('status'));
    $this->assertFalse($config->get('display.default.display_options.query.options.disable_sql_rewrite'));
  }

}
