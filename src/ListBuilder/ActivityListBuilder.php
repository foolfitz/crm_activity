<?php

declare(strict_types=1);

namespace Drupal\crm_activity\ListBuilder;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Url;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * Lists readable activities, optionally scoped to a contact.
 */
class ActivityListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  protected $limit = 25;

  /**
   * The contact whose timeline is being displayed.
   */
  protected ?int $contactId = NULL;

  /**
   * Restricts the list to a contact's participation in any role.
   */
  public function forContact(int $id): static {
    $this->contactId = $id;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  protected function getEntityListQuery(): QueryInterface {
    $query = $this->storage->getQuery()->accessCheck(TRUE)
      ->sort('activity_date', 'DESC')->sort('id', 'DESC')->pager($this->limit);
    if ($this->contactId !== NULL) {
      $query->condition($query->orConditionGroup()
        ->condition('source', $this->contactId)
        ->condition('targets', $this->contactId)
        ->condition('assignees', $this->contactId));
    }
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'subject' => $this->t('Subject'),
      'type' => $this->t('Type'),
      'date' => $this->t('Date'),
      'status' => $this->t('Status'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\crm_activity\Entity\ActivityInterface $entity */
    if (!$entity->access('view')) {
      return [];
    }
    return [
      'subject' => ['data' => $entity->toLink()->toRenderable()],
      'type' => ['data' => ['#plain_text' => $entity->get('type')->entity->label()]],
      'date' => ['data' => $entity->get('activity_date')->view(['label' => 'hidden'])],
      'status' => ['data' => $entity->get('status')->view(['label' => 'hidden', 'settings' => ['link' => FALSE]])],
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function render(): array {
    $build = parent::render();
    if ($this->moduleHandler()->moduleExists('views')) {
      $url = Url::fromRoute('view.crm_activity_my_open.page');
      // Site builders can remove the optional View or disable its page.
      try {
        if ($url->access()) {
          $build['my_open'] = [
            '#type' => 'link',
            '#title' => $this->t('My open activities'),
            '#url' => $url,
            '#weight' => -10,
          ];
        }
      }
      catch (RouteNotFoundException) {
        // No link is needed when the optional page does not exist.
      }
    }
    $build['#cache'] = [
      'contexts' => ['user', 'user.permissions', 'url.path', 'url.query_args:page'],
      'tags' => ['crm_activity_list', 'crm_contact_list', 'crm_user_contact_mapping_list'],
      'max-age' => 0,
    ];
    return $build;
  }

}
