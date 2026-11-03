<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Kernel;

use Drupal\Core\Entity\EntityStorageException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests default classifications and their configuration schema.
 */
#[Group('crm_activity')]
#[RunTestsInSeparateProcesses]
class ClassificationTest extends ActivityKernelTestBase {

  /**
   * Verifies status semantics and schema validation for custom categories.
   */
  public function testClassifications(): void {
    $manager = $this->container->get('entity_type.manager');
    $this->assertCount(4, $manager->getStorage('crm_activity_type')->loadMultiple());
    $this->assertCount(5, $manager->getStorage('crm_activity_medium')->loadMultiple());
    /** @var \Drupal\crm_activity\Entity\ActivityStatus[] $statuses */
    $statuses = $manager->getStorage('crm_activity_status')->loadMultiple();
    $this->assertSame('incomplete', $statuses['scheduled']->getCategory());
    $this->assertSame('incomplete', $statuses['in_progress']->getCategory());
    $this->assertSame('completed', $statuses['completed']->getCategory());
    $this->assertSame('cancelled', $statuses['cancelled']->getCategory());
    $data = $this->config('crm_activity.status.scheduled')->getRawData();
    $data['category'] = 'invalid';
    /** @var \Drupal\Core\Config\Schema\Mapping $typed */
    $typed = $this->container->get('config.typed')->createFromNameAndData('crm_activity.status.scheduled', $data);
    $this->assertCount(1, $typed->get('category')->validate());
  }

  /**
   * Programmatic saves cannot introduce categories without defined semantics.
   */
  public function testInvalidCategorySave(): void {
    $status = $this->entityTypeManager->getStorage('crm_activity_status')->create([
      'id' => 'invalid',
      'label' => 'Invalid',
      'category' => 'unknown',
    ]);
    $this->expectException(EntityStorageException::class);
    $status->save();
  }

}
