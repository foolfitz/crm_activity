<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity_case\Kernel;

use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests case relationships preserve standalone activities without disclosure.
 */
#[Group('crm_activity_case')]
#[RunTestsInSeparateProcesses]
class CaseViewsTest extends CaseKernelTestBase {

  /**
   * Tests optional and required relationships, permissions, and cache override.
   */
  public function testCaseRelationships(): void {
    $case = $this->caseEntity();
    $hidden = $this->caseEntity(['contact_id' => $this->contact('organization')->id()]);
    $visible = $this->activity(['case' => $case->id()]);
    $visible->save();
    $private = $this->activity(['case' => $hidden->id()]);
    $private->save();
    $standalone = $this->activity();
    $standalone->save();
    $view_entity = View::create([
      'id' => 'activity_case_relationship',
      'label' => 'Activity case relationship',
      'base_table' => 'crm_activity',
      'base_field' => 'id',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_plugin' => 'default',
          'display_options' => [
            'relationships' => [
              'case' => [
                'id' => 'case',
                'table' => 'crm_activity',
                'field' => 'case',
                'plugin_id' => 'standard',
                'required' => FALSE,
              ],
            ],
            'fields' => [
              'subject' => [
                'id' => 'subject',
                'table' => 'crm_activity',
                'field' => 'subject',
                'plugin_id' => 'field',
                'entity_type' => 'crm_activity',
                'entity_field' => 'subject',
              ],
              'label' => [
                'id' => 'label',
                'table' => 'crm_case',
                'field' => 'label',
                'plugin_id' => 'field',
                'entity_type' => 'crm_case',
                'entity_field' => 'label',
                'relationship' => 'case',
              ],
            ],
            'cache' => ['type' => 'tag'],
          ],
        ],
      ],
    ]);
    $view_entity->save();
    foreach ([
      [['view any crm activity', 'view any person crm contact', 'view crm case'], [$visible->id(), $standalone->id()]],
      [['view any crm activity', 'view any crm contact'], [$standalone->id()]],
    ] as [$permissions, $expected]) {
      $this->container->get('current_user')->setAccount($this->createUser($permissions));
      $view = $view_entity->getExecutable();
      $view->execute();
      $this->assertEqualsCanonicalizing($expected, array_map(static fn($row) => $row->_entity->id(), $view->result));
      $this->assertSame('none', $view->display_handler->getPlugin('cache')->getPluginId());
      $view->destroy();
    }
    $this->container->get('current_user')->setAccount($this->createUser([
      'view any crm activity', 'view any person crm contact', 'view crm case',
    ]));
    $displays = $view_entity->get('display');
    $displays['default']['display_options']['relationships']['case']['required'] = TRUE;
    $view_entity->set('display', $displays)->save();
    $view = $view_entity->getExecutable();
    $view->execute();
    $this->assertEquals([$visible->id()], array_map(static fn($row) => $row->_entity->id(), $view->result));
  }

}
