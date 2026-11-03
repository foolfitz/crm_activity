<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Entity;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityStorageInterface;

/**
 * Common classification properties and reference protection.
 */
trait ClassificationTrait {

  /**
   * The machine name.
   *
   * @var string
   */
  protected $id;

  /**
   * The label.
   *
   * @var string
   */
  protected $label;

  /**
   * The description.
   *
   * @var string
   */
  protected $description = '';

  /**
   * Determines whether current or historical activities use this setting.
   */
  public function isUsed(): bool {
    $manager = $this->entityTypeManager();
    if (!$manager->hasDefinition('crm_activity')) {
      return FALSE;
    }
    $field = substr($this->getEntityTypeId(), strlen('crm_activity_'));
    // Deletion protection must include records the administrator cannot view.
    return (bool) $manager->getStorage('crm_activity')->getQuery()
      ->accessCheck(FALSE)
      ->allRevisions()
      ->condition($field, $this->id())
      ->range(0, 1)
      ->execute();
  }

  /**
   * {@inheritdoc}
   */
  public static function preDelete(EntityStorageInterface $storage, array $entities): void {
    /** @var \Drupal\crm_activity\Entity\ClassificationInterface $entity */
    foreach ($entities as $entity) {
      if ($entity->isUsed()) {
        throw new EntityStorageException('Activity classifications in use cannot be deleted.');
      }
    }
    parent::preDelete($storage, $entities);
  }

}
