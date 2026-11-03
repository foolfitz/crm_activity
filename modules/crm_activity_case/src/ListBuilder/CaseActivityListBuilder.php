<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\ListBuilder;

use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\crm_activity\ListBuilder\ActivityListBuilder;

/**
 * Reuses the activity list with an optional case scope.
 */
class CaseActivityListBuilder extends ActivityListBuilder {

  /**
   * The case whose activities are listed.
   */
  protected ?int $caseId = NULL;

  /**
   * Limits the builder to one case.
   */
  public function forCase(int $id): static {
    $this->caseId = $id;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  protected function getEntityListQuery(): QueryInterface {
    $query = parent::getEntityListQuery();
    if ($this->caseId !== NULL) {
      $query->condition('case', $this->caseId);
    }
    return $query;
  }

}
