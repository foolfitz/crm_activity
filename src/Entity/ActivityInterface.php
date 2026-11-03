<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\RevisionLogInterface;

/**
 * Defines an interaction or task involving CRM contacts.
 */
interface ActivityInterface extends ContentEntityInterface, EntityChangedInterface, RevisionLogInterface {}
