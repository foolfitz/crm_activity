<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\crm_activity\Routing\ClassificationHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\crm_activity\Access\ClassificationAccessControlHandler;
use Drupal\crm_activity\Form\ClassificationForm;
use Drupal\crm_activity\ListBuilder\ClassificationListBuilder;

/**
 * Defines the activity medium configuration entity.
 */
#[ConfigEntityType(
  id: 'crm_activity_medium',
  label: new TranslatableMarkup('Activity medium'),
  label_collection: new TranslatableMarkup('Activity media'),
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
  config_prefix: 'medium',
  entity_keys: ['id' => 'id', 'label' => 'label', 'uuid' => 'uuid'],
  links: [
    'collection' => '/admin/structure/crm/activity-media',
    'add-form' => '/admin/structure/crm/activity-media/add',
    'edit-form' => '/admin/structure/crm/activity-media/{crm_activity_medium}',
    'delete-form' => '/admin/structure/crm/activity-media/{crm_activity_medium}/delete',
  ],
  config_export: ['id', 'label', 'description'],
)]
class ActivityMedium extends ConfigEntityBase implements ClassificationInterface {

  use ClassificationTrait;

}
