<?php

declare(strict_types=1);

namespace Drupal\crm_activity;

use Drupal\views\EntityViewsData;

/**
 * Adds semantic activity filters to the standard entity Views data.
 */
class ActivityViewsData extends EntityViewsData {

  /**
   * {@inheritdoc}
   */
  public function getViewsData() {
    $data = parent::getViewsData();
    $data['crm_activity']['status_category'] = [
      'title' => $this->t('Status category'),
      'help' => $this->t('Filter by completion category, including custom statuses.'),
      'filter' => ['id' => 'crm_activity_status_category'],
    ];
    $data['crm_activity']['current_assignee'] = [
      'title' => $this->t('Assigned to current contact'),
      'help' => $this->t('Use the contact mapped to the logged-in user.'),
      'filter' => ['id' => 'crm_activity_current_assignee'],
    ];
    // Revision access is deliberately unavailable in the MVP.
    unset($data['crm_activity_revision']['table']['base']);
    return $data;
  }

}
