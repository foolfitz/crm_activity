<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Kernel;

use Drupal\crm_activity\Controller\ActivityController;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that classification-dependent cache metadata is invalidated.
 */
#[Group('crm_activity')]
#[RunTestsInSeparateProcesses]
class ActivityCacheTagsTest extends ActivityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['views'];

  /**
   * Saving a classification invalidates metadata that depends on the list.
   */
  public function testClassificationListTagsAreInvalidated(): void {
    $checksum = $this->container->get('cache_tags.invalidator.checksum');

    $controller = $this->container->get('class_resolver')->getInstanceFromDefinition(ActivityController::class);
    $tags = $controller->collectionAccess($this->createUser(['view any crm activity']))->getCacheTags();
    $this->assertNotEmpty($tags);
    $before = $checksum->getCurrentChecksum($tags);
    $this->entityTypeManager->getStorage('crm_activity_type')->create([
      'id' => 'visit',
      'label' => 'Visit',
    ])->save();
    $this->assertNotSame($before, $checksum->getCurrentChecksum($tags), 'Adding an activity type invalidates collection access.');

    /** @var \Drupal\views\Plugin\views\filter\FilterPluginBase $filter */
    $filter = $this->container->get('plugin.manager.views.filter')->createInstance('crm_activity_status_category', []);
    $tags = $filter->getCacheTags();
    $this->assertNotEmpty($tags);
    $before = $checksum->getCurrentChecksum($tags);
    $this->entityTypeManager->getStorage('crm_activity_status')->create([
      'id' => 'waiting',
      'label' => 'Waiting',
      'category' => 'incomplete',
    ])->save();
    $this->assertNotSame($before, $checksum->getCurrentChecksum($tags), 'Adding a status invalidates the category filter.');
  }

}
