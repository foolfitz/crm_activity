<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBundleBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\crm_activity\Routing\ClassificationHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\crm_activity\Access\ClassificationAccessControlHandler;
use Drupal\crm_activity\Form\ClassificationForm;
use Drupal\crm_activity\ListBuilder\ClassificationListBuilder;

/**
 * Defines the activity type configuration entity.
 */
#[ConfigEntityType(
  id: 'crm_activity_type',
  label: new TranslatableMarkup('Activity type'),
  label_collection: new TranslatableMarkup('Activity types'),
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
  bundle_of: 'crm_activity',
  config_prefix: 'type',
  entity_keys: ['id' => 'id', 'label' => 'label', 'uuid' => 'uuid'],
  links: [
    'collection' => '/admin/structure/crm/activity-types',
    'add-form' => '/admin/structure/crm/activity-types/add',
    'edit-form' => '/admin/structure/crm/activity-types/{crm_activity_type}',
    'delete-form' => '/admin/structure/crm/activity-types/{crm_activity_type}/delete',
  ],
  config_export: ['id', 'label', 'description'],
)]
class ActivityType extends ConfigEntityBundleBase implements ClassificationInterface {

  use ClassificationTrait;

}
