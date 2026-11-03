<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity_case\Kernel;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\views\Entity\View;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies case permissions, contact visibility, aliases, counts, and Views.
 */
#[Group('crm_activity_case')]
#[RunTestsInSeparateProcesses]
class CaseAccessTest extends CaseKernelTestBase {

  /**
   * Tests single-entity access and SQL enforce the same case contact rules.
   */
  public function testCaseAccess(): void {
    $visible = $this->caseEntity();
    $private = $this->contact('organization');
    $hidden = $this->caseEntity(['contact_id' => $private->id()]);
    $owner_hidden = $this->caseEntity(['owner' => $private->id()]);
    $empty = $this->caseEntity(['contact_id' => NULL]);
    $broken = $this->caseEntity(['owner' => 999999]);
    $storage = $this->entityTypeManager->getStorage('crm_case');
    foreach ([
      [[], []],
      [['view crm case'], []],
      [['view any crm contact'], []],
      [['view crm case', 'view any person crm contact'], [$visible]],
      [['administer crm'], [$visible, $hidden, $owner_hidden]],
    ] as [$permissions, $expected]) {
      $user = $this->createUser($permissions);
      $this->container->get('current_user')->setAccount($user);
      $ids = array_map(static fn($case) => $case->id(), $expected);
      $this->assertEqualsCanonicalizing($ids, array_values($storage->getQuery()->accessCheck(TRUE)->execute()));
      $this->assertEquals(count($ids), $storage->getQuery()->accessCheck(TRUE)->count()->execute());
      foreach ([$visible, $hidden, $owner_hidden, $empty, $broken] as $case) {
        $this->assertSame(in_array($case->id(), $ids), $case->access('view', $user));
        $this->assertSame(in_array($case->id(), $ids), $case->access('view label', $user));
        $this->assertFalse($case->access('view all revisions', $user));
        if ($case->access('view', $user)) {
          $this->assertSame(0, CacheableMetadata::createFromObject($case->access('view', $user, TRUE))->getCacheMaxAge());
        }
      }
    }
    $reader = $this->createUser(['view crm case', 'view any person crm contact']);
    $this->container->get('current_user')->setAccount($reader);
    $query = $this->container->get('database')->select('crm_case', 'first_case');
    $query->join('crm_case', 'other_case', 'other_case.id = :id', [':id' => $hidden->id()]);
    $query->fields('first_case', ['id'])->addTag('crm_case_access');
    $this->assertSame([], $query->execute()->fetchCol());
    $this->assertSame([], $storage->getQuery()->allRevisions()->accessCheck(TRUE)->execute());
    $build = $this->entityTypeManager->getListBuilder('crm_case')->render();
    $this->assertStringContainsString('Total cases: 1', (string) $build['summary']['#markup']);
    $this->assertSame(0, $build['#cache']['max-age']);

    View::create([
      'id' => 'case_access',
      'label' => 'Case access',
      'base_table' => 'crm_case',
      'base_field' => 'id',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_plugin' => 'default',
          'display_options' => [
            'cache' => ['type' => 'tag'],
            'fields' => ['id' => ['id' => 'id', 'table' => 'crm_case', 'field' => 'id', 'plugin_id' => 'field']],
          ],
        ],
      ],
    ])->save();
    $view = Views::getView('case_access');
    $view->execute();
    $this->assertEquals([$visible->id()], array_column($view->result, 'id'));
    $this->assertSame('none', $view->display_handler->getPlugin('cache')->getPluginId());
  }

}
