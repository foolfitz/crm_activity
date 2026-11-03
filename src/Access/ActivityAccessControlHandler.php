<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\crm_activity\Entity\ActivityInterface;

/**
 * Requires activity permissions and view access to every participant.
 */
class ActivityAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    $verb = match ($operation) {
      'view', 'view label' => 'view',
      'update' => 'edit',
      'delete' => 'delete',
      default => NULL,
    };
    if ($verb === NULL || !$entity instanceof ActivityInterface) {
      return AccessResult::forbidden();
    }
    $result = AccessResult::allowedIfHasPermissions($account, [
      'administer crm',
      "$verb any crm activity",
      "$verb any {$entity->bundle()} crm activity",
    ], 'OR')->addCacheableDependency($entity)
      ->addCacheContexts(['user'])
      ->addCacheTags(['crm_contact_list', 'crm_user_contact_mapping_list'])
      // CRM grant writers do not expose a shared cache invalidation contract.
      ->setCacheMaxAge(0);
    if ($entity->get('targets')->isEmpty()) {
      return AccessResult::forbidden()->addCacheableDependency($result);
    }
    foreach (['source', 'targets', 'assignees'] as $field) {
      foreach ($entity->get($field) as $item) {
        if ($item->isEmpty()) {
          continue;
        }
        $contact = $item->get('entity')->getValue();
        if (!$contact || $contact->isNew()) {
          return AccessResult::forbidden()->addCacheableDependency($result);
        }
        $result = $result->andIf($contact->access('view', $account, TRUE))
          ->addCacheableDependency($contact);
      }
    }
    return $result;
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL) {
    return AccessResult::allowedIfHasPermissions($account, [
      'administer crm', 'create crm activity', "create $entity_bundle crm activity",
    ], 'OR');
  }

  /**
   * {@inheritdoc}
   */
  protected function checkFieldAccess($operation, FieldDefinitionInterface $field_definition, AccountInterface $account, ?FieldItemListInterface $items = NULL) {
    if ($operation === 'edit' && in_array($field_definition->getName(), [
      'generated', 'uid', 'created', 'changed', 'revision_uid', 'revision_timestamp', 'revision_log',
    ], TRUE)) {
      return AccessResult::forbidden();
    }
    return parent::checkFieldAccess($operation, $field_definition, $account, $items);
  }

}
