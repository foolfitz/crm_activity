<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Storage;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;

/**
 * Indexes activity timelines and open-task queries.
 */
class ActivityStorageSchema extends SqlContentEntityStorageSchema {

  /**
   * {@inheritdoc}
   */
  protected function getEntitySchema(ContentEntityTypeInterface $entity_type, $reset = FALSE) {
    $schema = parent::getEntitySchema($entity_type, $reset);
    $table = $entity_type->getBaseTable();
    $schema[$table]['indexes']['activity_date_id'] = ['activity_date', 'id'];
    $schema[$table]['indexes']['activity_status_date'] = ['status', 'activity_date'];
    return $schema;
  }

}
