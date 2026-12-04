<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity_case\Kernel;

use Drupal\crm_case\Entity\CrmCaseInterface;
use Drupal\Tests\crm_activity\Kernel\ActivityKernelTestBase;

/**
 * Installs case integration alongside the real CRM and activity schemas.
 */
abstract class CaseKernelTestBase extends ActivityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['workflows', 'crm_case', 'crm_activity_case', 'views'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('crm_case');
    $this->installEntitySchema('crm_case_activity');
    $this->installSchema('crm_activity_case', ['crm_activity_case_transition']);

    // Optional comment fields need the contact and case tables in place.
    $this->enableModules(['comment']);
    $this->entityTypeManager = $this->container->get('entity_type.manager');
    $this->state = $this->container->get('state');
    $this->installEntitySchema('comment');
    $this->installSchema('comment', ['comment_entity_statistics']);
    $this->installConfig(['comment', 'crm_case', 'crm_activity_case']);
    $schema = $this->container->get('database')->schema();
    foreach (['crm_contact', 'crm_case'] as $entity_type) {
      $this->assertTrue($schema->tableExists($entity_type . '__comment'));
      $this->assertTrue($schema->tableExists($entity_type . '_revision__comment'));
    }
    $this->entityTypeManager->getStorage('crm_case_type')->create([
      'id' => 'support',
      'label' => 'Support',
      'workflow' => 'crm_case_default',
    ])->save();
  }

  /**
   * Creates a persisted case with a client contact.
   */
  protected function caseEntity(array $values = []): CrmCaseInterface {
    /** @var \Drupal\crm_case\Entity\CrmCaseInterface $case */
    $case = $this->entityTypeManager->getStorage('crm_case')->create($values + [
      'bundle' => 'support',
      'label' => 'Support request',
      'contact_id' => $this->contact()->id(),
    ]);
    $case->save();
    return $case;
  }

}
