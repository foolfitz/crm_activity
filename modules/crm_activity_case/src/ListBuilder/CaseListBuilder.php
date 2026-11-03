<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\ListBuilder;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * Lists cases and counts only cases the current user can read.
 */
class CaseListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return ['label' => $this->t('Case'), 'state' => $this->t('Workflow state')] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\crm_case\Entity\CrmCaseInterface $entity */
    if (!$entity->access('view')) {
      return [];
    }
    return [
      'label' => ['data' => $entity->toLink()->toRenderable()],
      'state' => ['data' => ['#plain_text' => $entity->get('workflow_state')->value]],
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function render(): array {
    $build = parent::render();
    $build['summary']['#markup'] = $this->t('Total cases: @total', [
      '@total' => $this->storage->getQuery()->accessCheck(TRUE)->count()->execute(),
    ]);
    $build['#cache']['max-age'] = 0;
    $build['#cache']['contexts'] = ['user'];
    return $build;
  }

}
