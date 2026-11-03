<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Form;

use Drupal\Core\Form\FormStateInterface;
use Drupal\crm_case\Form\CrmCaseForm;

/**
 * Preserves the original state until the upstream form applies a transition.
 */
class CaseForm extends CrmCaseForm {

  /**
   * {@inheritdoc}
   */
  public function buildEntity(array $form, FormStateInterface $form_state) {
    /** @var \Drupal\crm_case\Entity\CrmCaseInterface $original */
    $original = $this->entity;
    /** @var \Drupal\crm_case\Entity\CrmCaseInterface $entity */
    $entity = parent::buildEntity($form, $form_state);
    if (!$original->isNew()) {
      // The select is a transition request. Copying it straight into the entity
      // would make CrmCaseForm::save() see identical old and new states.
      $entity->setWorkflowState($original->getWorkflowState());
    }
    return $entity;
  }

}
