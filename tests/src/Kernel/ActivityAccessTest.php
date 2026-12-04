<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Kernel;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Form\FormState;
use Drupal\Core\Session\AccountInterface;
use Drupal\crm_activity\Plugin\Field\FieldWidget\ParticipantAutocompleteWidget;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Exercises real entity access, SQL filtering, grants, and write validation.
 */
#[Group('crm_activity')]
#[RunTestsInSeparateProcesses]
class ActivityAccessTest extends ActivityKernelTestBase {

  /**
   * Checks every role, bundle permissions, count queries, and SQL aliases.
   */
  public function testPermissionMatrix(): void {
    $person = $this->contact();
    $other = $this->contact();
    $organization = $this->contact('organization');
    $visible = $this->activity(['targets' => [$person->id(), $other->id()], 'source' => $person->id()]);
    $visible->save();
    $meeting = $this->activity(['type' => 'meeting', 'targets' => [$person->id()]]);
    $meeting->save();
    $hidden = [];
    foreach (['source', 'targets', 'assignees'] as $field) {
      $activity = $this->activity(['targets' => [$person->id()]]);
      $activity->set($field, $field === 'source' ? $organization->id() : [$person->id(), $organization->id()]);
      $activity->save();
      $hidden[] = $activity;
    }
    $orphan = $this->activity(['targets' => [999999]]);
    $orphan->save();
    $empty = $this->activity(['targets' => []]);
    $empty->save();

    foreach ([[], ['view any crm activity'], ['view any crm contact'], ['administer crm activity']] as $permissions) {
      $this->assertVisible($this->createUser($permissions), []);
    }
    $this->assertVisible($this->createUser(['view any crm activity', 'view any crm contact label']), []);
    $reader = $this->createUser(['view any crm activity', 'view any person crm contact']);
    $this->assertVisible($reader, [$visible, $meeting]);
    foreach ($hidden as $activity) {
      $this->assertFalse($activity->access('view', $reader));
      $this->assertFalse($activity->access('view label', $reader));
    }
    $query = $this->container->get('database')->select('crm_activity', 'private_activity');
    $query->fields('private_activity', ['id'])->condition('private_activity.id', $hidden[0]->id());
    $alias = $query->innerJoin('crm_activity', 'public_activity', '%alias.id = :public_id', [':public_id' => $visible->id()]);
    $query->addField($alias, 'subject');
    $query->addTag('crm_activity_access');
    $this->assertSame([], $query->execute()->fetchAll());
    $this->assertTrue($visible->access('view label', $reader));
    $this->assertFalse($visible->access('update', $reader));
    $this->assertFalse($visible->access('view revision', $reader));
    $this->assertSame(0, CacheableMetadata::createFromObject($visible->access('view', $reader, TRUE))->getCacheMaxAge());
    $this->assertVisible($this->createUser(['view any task crm activity', 'view any person crm contact']), [$visible]);
    $this->assertVisible($this->createUser(['administer crm']), [$visible, $meeting, ...$hidden]);
    $editor = $this->createUser(['edit any crm activity', 'delete any crm activity', 'view any person crm contact']);
    $this->assertTrue($visible->access('update', $editor));
    $this->assertTrue($visible->access('delete', $editor));
    $this->assertFalse($hidden[0]->access('update', $editor));
    $this->assertFalse($visible->get('generated')->access('edit', $editor));
    $this->assertFalse($orphan->access('view', $reader));
    $this->assertFalse($empty->access('view', $reader));
  }

  /**
   * Requires full contact view for prepopulated participant widgets.
   */
  public function testParticipantWidgetDefaults(): void {
    $contact = $this->contact();
    $activity = $this->activity(['targets' => [$contact->id()]]);
    $display = EntityFormDisplay::collectRenderDisplay($activity, 'default');
    $widget = $display->getRenderer('targets');
    $this->assertInstanceOf(ParticipantAutocompleteWidget::class, $widget);
    $form = ['#parents' => []];
    foreach ([TRUE, FALSE] as $label_access) {
      $permissions = ['create crm activity'];
      if ($label_access) {
        $permissions[] = 'view any crm contact label';
      }
      $this->setCurrentUser($this->createUser($permissions));
      $this->assertSame($label_access, $contact->access('view label'));
      $this->assertFalse($contact->access('view'));
      $element = $widget->form($activity->get('targets'), $form, new FormState());
      $input = $element['widget'][0]['target_id'];
      $this->assertSame('- Restricted access - (' . $contact->id() . ')', $input['#default_value']);
      $this->assertFalse($input['#process_default_value']);
    }

    $this->setCurrentUser($this->createUser(['create crm activity', 'view any person crm contact']));
    $element = $widget->form($activity->get('targets'), $form, new FormState());
    $this->assertSame($contact->label() . ' (' . $contact->id() . ')', $element['widget'][0]['target_id']['#default_value']);
    $this->assertFalse($element['widget'][0]['target_id']['#process_default_value']);
  }

  /**
   * Checks mapping permissions and grant revocation on a fresh access check.
   */
  public function testMappingsAndGrants(): void {
    $person = $this->contact();
    $activity = $this->activity(['targets' => [$person->id()]]);
    $activity->save();
    $user = $this->createUser(['view any crm activity', 'view mapped crm contact']);
    $this->assertVisible($user, []);
    /** @var \Drupal\crm\Entity\UserContactMappingInterface $mapping */
    $mapping = $this->entityTypeManager->getStorage('crm_user_contact_mapping')->create([
      'user' => $user->id(),
      'crm_contact' => $person->id(),
    ]);
    $mapping->save();
    $this->assertVisible($user, [$activity]);
    $mapping->delete();
    $this->assertVisible($user, []);
    $grantee = $this->createUser(['view any crm activity']);
    /** @var \Drupal\crm\Entity\UserContactMappingInterface $mapping */
    $mapping = $this->entityTypeManager->getStorage('crm_user_contact_mapping')->create([
      'user' => $grantee->id(),
      'crm_contact' => $person->id(),
      'grant_view' => TRUE,
    ]);
    $mapping->save();
    $this->assertVisible($grantee, [$activity]);
    $mapping->set('grant_view', FALSE)->save();
    $this->assertVisible($grantee, []);
  }

  /**
   * Validates submitted references rather than trusting existing edit access.
   */
  public function testParticipantValidation(): void {
    $reader = $this->createUser(['create crm activity', 'view any person crm contact']);
    $this->setCurrentUser($reader);
    $person = $this->contact();
    $activity = $this->activity(['targets' => [$person->id()], 'source' => $person->id()]);
    $this->assertCount(0, $activity->validate());
    $activity->save();
    $activity->get('targets')->appendItem($person->id());
    $this->assertStringContainsString('only once', (string) $activity->validate());
    $activity->set('targets', [$this->contact('organization')->id()]);
    $this->assertStringContainsString('contact you can view', (string) $activity->validate());
    $activity->set('targets', [999999]);
    $this->assertStringContainsString('contact you can view', (string) $activity->validate());
    $handler = $this->entityTypeManager->getAccessControlHandler('crm_activity');
    $this->assertTrue($handler->createAccess('task', $reader));
    $this->assertFalse($handler->createAccess('task', $this->createUser([])));
  }

  /**
   * Compares entity query, count, Views-style SQL, and single-entity access.
   */
  protected function assertVisible(AccountInterface $account, array $expected): void {
    $this->setCurrentUser($account);
    // Model separate HTTP requests after permission or mapping changes.
    foreach (['crm_contact', 'crm_activity'] as $type) {
      $this->entityTypeManager->getAccessControlHandler($type)->resetCache();
    }
    $ids = array_map(static fn($entity) => (int) $entity->id(), $expected);
    sort($ids);
    $actual = array_values(array_map('intval', $this->activities()->getQuery()->accessCheck(TRUE)->sort('id')->execute()));
    $this->assertSame($ids, $actual);
    $this->assertSame(count($ids), (int) $this->activities()->getQuery()->accessCheck(TRUE)->count()->execute());
    $query = $this->container->get('database')->select('crm_activity', 'views_activity');
    $query->fields('views_activity', ['id'])->addTag('crm_activity_access')->orderBy('views_activity.id');
    $this->assertSame($ids, array_map('intval', $query->execute()->fetchCol()));
    foreach ($this->activities()->loadMultiple() as $entity) {
      $this->assertSame(in_array((int) $entity->id(), $ids, TRUE), $entity->access('view', $account));
    }
  }

}
