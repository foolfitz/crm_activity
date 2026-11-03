<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity_case\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests installation over existing activities and removal of integration data.
 */
#[Group('crm_activity_case')]
#[RunTestsInSeparateProcesses]
class CaseLifecycleTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['crm_activity'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests installation, safe uninstall, and historical reference protection.
   */
  public function testInstallAndRetention(): void {
    $manager = $this->container->get('entity_type.manager');
    $client = $manager->getStorage('crm_contact')->create(['type' => 'person']);
    $client->save();
    $activity = $manager->getStorage('crm_activity')->create([
      'type' => 'task',
      'subject' => 'Existing task',
      'activity_date' => '2026-11-04T01:00:00',
      'targets' => [$client->id()],
    ]);
    $activity->save();
    $installer = $this->container->get('module_installer');
    $installer->install(['crm_activity_case']);
    $this->container = \Drupal::getContainer();
    $installer = $this->container->get('module_installer');
    $manager = $this->container->get('entity_type.manager');
    /** @var \Drupal\crm_activity\Entity\ActivityInterface $activity */
    $activity = $manager->getStorage('crm_activity')->loadUnchanged($activity->id());
    $this->assertTrue($activity->get('case')->isEmpty());
    $this->assertTrue($installer->uninstall(['crm_activity_case']));
    $this->container = \Drupal::getContainer();
    $installer = $this->container->get('module_installer');
    $installer->install(['crm_activity_case']);
    $this->container = \Drupal::getContainer();
    $installer = $this->container->get('module_installer');
    $manager = $this->container->get('entity_type.manager');
    $manager->getStorage('crm_case_type')->create(['id' => 'support', 'label' => 'Support'])->save();
    $case = $manager->getStorage('crm_case')->create([
      'bundle' => 'support',
      'label' => 'Retained case',
      'contact_id' => $client->id(),
    ]);
    $case->save();
    /** @var \Drupal\crm_activity\Entity\ActivityInterface $activity */
    $activity = $manager->getStorage('crm_activity')->loadUnchanged($activity->id());
    $activity->set('case', $case->id())->save();
    $activity->setNewRevision(TRUE);
    $activity->set('case', NULL)->save();
    $reasons = $installer->validateUninstall(['crm_activity_case']);
    $this->assertArrayHasKey('crm_activity_case', $reasons);
    $this->assertContains('Activities or their revisions still reference cases', $reasons['crm_activity_case']);
    $activity->delete();
    $this->assertTrue($installer->uninstall(['crm_activity_case']));
    $this->container = \Drupal::getContainer();
    $installer = $this->container->get('module_installer');
    $this->assertNotNull($this->container->get('entity_type.manager')->getStorage('crm_case')->load($case->id()));
  }

}
