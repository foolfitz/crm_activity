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
