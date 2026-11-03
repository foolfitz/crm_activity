<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Validates participant visibility and unique references within each role.
 */
#[Constraint(
  id: 'ActivityParticipants',
  label: new TranslatableMarkup('Activity participants', [], ['context' => 'Validation']),
  type: 'entity',
)]
class ActivityParticipantsConstraint extends SymfonyConstraint {

  /**
   * A participant cannot be used.
   *
   * @var string
   */
  public $inaccessible = 'Select an existing contact you can view.';

  /**
   * A participant is repeated within a role.
   *
   * @var string
   */
  public $duplicate = 'A contact can appear only once in each participant role.';

}
