<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Kernel;

use Drupal\Core\Entity\ContentEntityStorageInterface;
use Drupal\crm\Entity\ContactInterface;
use Drupal\crm_activity\Entity\ActivityInterface;
use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;

/**
 * Installs the real CRM schema for activity integration tests.
 */
abstract class ActivityKernelTestBase extends EntityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'address', 'crm', 'datetime', 'file', 'image', 'media',
    'inline_entity_form', 'primary_entity_reference', 'name', 'telephone',
    'options', 'text', 'filter', 'crm_activity',
  ];

  /**
   * Activity storage.
   */
  protected function activities(): ContentEntityStorageInterface {
    /** @var \Drupal\Core\Entity\ContentEntityStorageInterface $storage */
    $storage = $this->entityTypeManager->getStorage('crm_activity');
    return $storage;
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['crm_contact', 'crm_contact_method', 'crm_relationship', 'crm_user_contact_mapping', 'crm_activity'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('crm', ['crm_contact_access']);
    $this->installConfig(['crm', 'crm_activity', 'media', 'name', 'user', 'filter']);
    // Reserve uid 1 so restricted users do not bypass access checks.
    $this->entityTypeManager->getStorage('user')->create(['name' => 'root_placeholder'])->save();
  }

  /**
   * Creates a contact of the requested bundle.
   */
  protected function contact(string $type = 'person'): ContactInterface {
    /** @var \Drupal\crm\Entity\ContactInterface $contact */
    $contact = $this->entityTypeManager->getStorage('crm_contact')->create([
      'type' => $type,
      'full_name' => ['given' => 'Test', 'family' => $this->randomMachineName()],
    ]);
    $contact->save();
    return $contact;
  }

  /**
   * Creates an unsaved activity with a required target.
   */
  protected function activity(array $values = []): ActivityInterface {
    /** @var \Drupal\crm_activity\Entity\ActivityInterface $activity */
    $activity = $this->activities()->create($values + [
      'type' => 'task',
      'subject' => 'Follow up',
      'activity_date' => '2026-11-04T01:00:00',
      'targets' => [$this->contact()->id()],
    ]);
    return $activity;
  }

}
