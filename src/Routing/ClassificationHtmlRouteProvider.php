<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Routing;

use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;

/**
 * Allows both CRM administrators and activity configuration administrators.
 */
class ClassificationHtmlRouteProvider extends AdminHtmlRouteProvider {

  /**
   * {@inheritdoc}
   */
  protected function getCollectionRoute(EntityTypeInterface $entity_type) {
    $route = parent::getCollectionRoute($entity_type);
    if ($route) {
      $route->setRequirement('_permission', 'administer crm activity+administer crm');
    }
    return $route;
  }

}
