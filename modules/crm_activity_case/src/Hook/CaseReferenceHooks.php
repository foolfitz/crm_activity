<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Hook;

use Drupal\crm_activity_case\ListBuilder\CaseActivityListBuilder;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\crm_activity\Entity\ActivityInterface;

/**
 * Adds the optional case reference and requires access to its case.
 */
final class CaseReferenceHooks {

  /**
   * Implements hook_entity_base_field_info().
   */
  #[Hook('entity_base_field_info')]
  public function fields(EntityTypeInterface $type): array {
    if ($type->id() !== 'crm_activity') {
      return [];
    }
    return [
      'case' => BaseFieldDefinition::create('entity_reference')
        ->setLabel(new TranslatableMarkup('Case'))
        ->setSetting('target_type', 'crm_case')
        ->setRevisionable(TRUE)
        ->setDisplayOptions('form', ['type' => 'entity_reference_autocomplete', 'weight' => 5])
        ->setDisplayOptions('view', ['type' => 'entity_reference_label', 'weight' => 5])
        ->setDisplayConfigurable('form', TRUE)
        ->setDisplayConfigurable('view', TRUE),
    ];
  }

  /**
   * Implements hook_entity_type_alter().
   */
  #[Hook('entity_type_alter')]
  public function alter(array &$types): void {
    $types['crm_activity']->addConstraint('CaseReferences');
    $types['crm_case']->addConstraint('CaseReferences');
    $types['crm_activity']->setHandlerClass('list_builder', CaseActivityListBuilder::class);
  }

  /**
   * Implements hook_crm_activity_access().
   */
  #[Hook('crm_activity_access')]
  public function access(ActivityInterface $entity, string $operation, AccountInterface $account): AccessResult {
    if ($entity->get('case')->isEmpty()) {
      return AccessResult::neutral();
    }
    $case = $entity->get('case')->entity;
    return AccessResult::forbiddenIf(!$case || !$case->access('view', $account))
      ->addCacheableDependency($entity)->addCacheContexts(['user'])->setCacheMaxAge(0);
  }

}
