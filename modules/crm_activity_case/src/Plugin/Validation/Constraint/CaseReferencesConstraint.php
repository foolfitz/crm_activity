<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Requires readable cases and case contacts on submitted entities.
 */
#[Constraint(
  id: 'CaseReferences',
  label: new TranslatableMarkup('Readable case references', [], ['context' => 'Validation']),
  type: 'entity',
)]
class CaseReferencesConstraint extends SymfonyConstraint {

  /**
   * The error for a missing or inaccessible reference.
   */
  public string $inaccessible = 'Select an existing record you can view.';

}
