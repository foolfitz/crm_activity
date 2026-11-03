<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Kernel;

use Drupal\Core\Entity\EntityStorageInterface;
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
  protected EntityStorageInterface $activities;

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
    $this->activities = $this->entityTypeManager->getStorage('crm_activity');
    // Reserve uid 1 so restricted users do not bypass access checks.
    $this->entityTypeManager->getStorage('user')->create(['name' => 'root_placeholder'])->save();
  }

  /**
   * Creates a contact of the requested bundle.
   */
  protected function contact(string $type = 'person') {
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
  protected function activity(array $values = []) {
    return $this->activities->create($values + [
      'type' => 'task',
      'subject' => 'Follow up',
      'activity_date' => '2026-11-04T01:00:00',
      'targets' => [$this->contact()->id()],
    ]);
  }

}
