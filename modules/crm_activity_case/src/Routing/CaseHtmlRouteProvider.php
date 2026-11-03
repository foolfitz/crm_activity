<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Routing;

use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;

/**
 * Allows case readers to use the access-filtered case collection.
 */
class CaseHtmlRouteProvider extends AdminHtmlRouteProvider {

  /**
   * {@inheritdoc}
   */
  protected function getCollectionRoute(EntityTypeInterface $entity_type) {
    $route = parent::getCollectionRoute($entity_type);
    if ($route) {
      $route->setRequirements(['_permission' => 'view crm case+administer crm']);
    }
    return $route;
  }

}
