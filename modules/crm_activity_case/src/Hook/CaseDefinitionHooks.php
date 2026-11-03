<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Hook;

use Drupal\crm_activity_case\Routing\CaseHtmlRouteProvider;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\crm_activity_case\Access\CaseAccessControlHandler;
use Drupal\crm_activity_case\ListBuilder\CaseListBuilder;

/**
 * Applies integration access and cache policies without patching CRM Case.
 */
final class CaseDefinitionHooks {

  /**
   * Implements hook_entity_type_alter().
   */
  #[Hook('entity_type_alter')]
  public function alter(array &$types): void {
    $types['crm_case']->setHandlerClass('access', CaseAccessControlHandler::class);
    $types['crm_case']->setHandlerClass('list_builder', CaseListBuilder::class);
    $providers = $types['crm_case']->getRouteProviderClasses();
    $providers['html'] = CaseHtmlRouteProvider::class;
    $types['crm_case']->setHandlerClass('route_provider', $providers);
    $types['crm_case']->set('render_cache', FALSE);
    $types['crm_case']->set('show_revision_ui', FALSE);
  }

  /**
   * Implements hook_crm_case_activity_access().
   */
  #[Hook('crm_case_activity_access')]
  public function logAccess(ContentEntityInterface $entity, string $operation, AccountInterface $account): AccessResult {
    $case = $entity->get('case_id')->entity;
    return AccessResult::forbiddenIf(!$case || !$case->access('view', $account))
      ->addCacheableDependency($entity)->addCacheContexts(['user'])->setCacheMaxAge(0);
  }

}
