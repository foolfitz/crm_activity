<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\crm_activity\Routing\ClassificationHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\crm_activity\Access\ClassificationAccessControlHandler;
use Drupal\crm_activity\Form\ClassificationForm;
use Drupal\crm_activity\ListBuilder\ClassificationListBuilder;

/**
 * Defines the activity status configuration entity.
 */
#[ConfigEntityType(
  id: 'crm_activity_status',
  label: new TranslatableMarkup('Activity status'),
  label_collection: new TranslatableMarkup('Activity statuses'),
  handlers: [
    'access' => ClassificationAccessControlHandler::class,
    'list_builder' => ClassificationListBuilder::class,
    'form' => [
      'add' => ClassificationForm::class,
      'edit' => ClassificationForm::class,
      'delete' => EntityDeleteForm::class,
    ],
    'route_provider' => ['html' => ClassificationHtmlRouteProvider::class],
  ],
  admin_permission: 'administer crm activity',
  config_prefix: 'status',
  entity_keys: ['id' => 'id', 'label' => 'label', 'uuid' => 'uuid'],
  links: [
    'collection' => '/admin/structure/crm/activity-statuses',
    'add-form' => '/admin/structure/crm/activity-statuses/add',
    'edit-form' => '/admin/structure/crm/activity-statuses/{crm_activity_status}',
    'delete-form' => '/admin/structure/crm/activity-statuses/{crm_activity_status}/delete',
  ],
  config_export: ['id', 'label', 'description', 'category'],
)]
class ActivityStatus extends ConfigEntityBase implements ClassificationInterface {

  use ClassificationTrait;

  /**
   * The status category.
   *
   * @var string
   */
  protected $category = 'incomplete';

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage): void {
    if (!in_array($this->category, ['incomplete', 'completed', 'cancelled'], TRUE)) {
      throw new EntityStorageException('Invalid activity status category.');
    }
    parent::preSave($storage);
  }

  /**
   * Returns the stable status category.
   */
  public function getCategory(): string {
    return $this->category;
  }

}
