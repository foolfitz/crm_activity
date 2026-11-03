<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Entity;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Defines an activity classification with deletion protection.
 */
interface ClassificationInterface extends ConfigEntityInterface {

  /**
   * Determines whether any current or historical activity uses this setting.
   */
  public function isUsed(): bool;

}
