<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Routing;

use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider;
use Drupal\crm_activity\Controller\ActivityController;

/**
 * Exposes activity routes with bundle-aware collection access.
 */
class ActivityHtmlRouteProvider extends DefaultHtmlRouteProvider {

  /**
   * {@inheritdoc}
   */
  protected function getCollectionRoute(EntityTypeInterface $entity_type) {
    $route = parent::getCollectionRoute($entity_type);
    if ($route) {
      $route->setRequirements(['_custom_access' => ActivityController::class . '::collectionAccess']);
    }
    return $route;
  }

}
