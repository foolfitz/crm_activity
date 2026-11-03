<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Hook;

use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\crm_activity_case\Form\CaseForm;

/**
 * Connects case forms to transition recording and readable contact labels.
 */
final class CaseFormHooks {

  /**
   * Implements hook_entity_type_alter().
   */
  #[Hook('entity_type_alter')]
  public function alter(array &$types): void {
    $types['crm_case']->setFormClass('default', CaseForm::class);
  }

  /**
   * Implements hook_entity_base_field_info_alter().
   */
  #[Hook('entity_base_field_info_alter')]
  public function fields(array &$fields, EntityTypeInterface $type): void {
    if ($type->id() === 'crm_case') {
      foreach (['contact_id', 'owner'] as $name) {
        $options = $fields[$name]->getDisplayOptions('form');
        $options['type'] = 'crm_activity_participant_autocomplete';
        $fields[$name]->setDisplayOptions('form', $options);
        $options = $fields[$name]->getDisplayOptions('view');
        $options['type'] = 'crm_activity_participant_label';
        $fields[$name]->setDisplayOptions('view', $options);
      }
    }
  }

}
