<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Plugin\Field\FieldFormatter;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\Plugin\Field\FieldFormatter\EntityReferenceLabelFormatter;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Displays participant labels using the activity's full-contact view policy.
 */
#[FieldFormatter(
  id: 'crm_activity_participant_label',
  label: new TranslatableMarkup('Activity participant label'),
  field_types: ['entity_reference'],
)]
class ParticipantLabelFormatter extends EntityReferenceLabelFormatter {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity) {
    $access = $entity->access('view', NULL, TRUE);
    return AccessResult::allowedIf($access->isAllowed())->addCacheableDependency($access);
  }

}
