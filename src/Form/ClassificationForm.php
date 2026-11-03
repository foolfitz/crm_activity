<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Form;

use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\crm_activity\Entity\ActivityStatus;

/**
 * Edits an activity type, status, or medium.
 */
class ClassificationForm extends EntityForm {

  /**
   * The classification being edited.
   *
   * @var \Drupal\crm_activity\Entity\ClassificationInterface
   */
  protected $entity;

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state) {
    $form = parent::form($form, $form_state);
    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#default_value' => $this->entity->label(),
      '#required' => TRUE,
      '#maxlength' => 255,
    ];
    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $this->entity->id(),
      '#disabled' => !$this->entity->isNew(),
      '#machine_name' => ['exists' => [$this, 'exists']],
    ];
    $form['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Description'),
      '#default_value' => $this->entity->get('description'),
    ];
    if ($this->entity instanceof ActivityStatus) {
      $form['category'] = [
        '#type' => 'select',
        '#title' => $this->t('Category'),
        '#options' => [
          'incomplete' => $this->t('Incomplete'),
          'completed' => $this->t('Completed'),
          'cancelled' => $this->t('Cancelled'),
        ],
        '#default_value' => $this->entity->getCategory(),
        '#required' => TRUE,
      ];
    }
    return $form;
  }

  /**
   * Checks whether a machine name already exists.
   */
  public function exists(string $id): bool {
    return (bool) $this->entityTypeManager->getStorage($this->entity->getEntityTypeId())->load($id);
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state) {
    $result = $this->entity->save();
    $this->messenger()->addStatus($this->t('Saved %label.', ['%label' => $this->entity->label()]));
    $form_state->setRedirectUrl($this->entity->toUrl('collection'));
    return $result;
  }

}
