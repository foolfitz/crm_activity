<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\crm\Service\UserContactMappingInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Edits activities and defaults the source to the current user's contact.
 */
class ActivityForm extends ContentEntityForm {

  /**
   * The user-contact mapping service.
   */
  protected UserContactMappingInterface $mapping;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    $instance = parent::create($container);
    $instance->mapping = $container->get('crm.user_contact_mapping');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function prepareEntity(): void {
    parent::prepareEntity();
    if ($this->entity->isNew() && $this->entity->get('source')->isEmpty() && $this->currentUser()->isAuthenticated()) {
      $id = $this->mapping->getContactIdFromUserId($this->currentUser()->id());
      if ($id) {
        $contact = $this->entityTypeManager->getStorage('crm_contact')->load($id);
        if ($contact && $contact->access('view')) {
          $this->entity->set('source', $id);
        }
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state) {
    $result = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Saved %subject.', ['%subject' => $this->entity->label()]));
    $form_state->setRedirectUrl($this->entity->toUrl('canonical'));
    return $result;
  }

}
