<?php

declare(strict_types=1);

namespace Drupal\crm_activity\ListBuilder;

use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;

/**
 * Lists activity classifications.
 */
class ClassificationListBuilder extends ConfigEntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return ['label' => $this->t('Label'), 'id' => $this->t('Machine name')] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    return ['label' => $entity->label(), 'id' => $entity->id()] + parent::buildRow($entity);
  }

}
