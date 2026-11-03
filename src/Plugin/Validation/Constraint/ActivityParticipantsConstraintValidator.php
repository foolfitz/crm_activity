<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\crm_activity\Entity\ActivityInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates submitted participants, including changes to existing activities.
 */
final class ActivityParticipantsConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  /**
   * Constructs the validator.
   */
  public function __construct(private readonly AccountProxyInterface $currentUser) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('current_user'));
  }

  /**
   * {@inheritdoc}
   */
  public function validate($value, Constraint $constraint): void {
    if (!$value instanceof ActivityInterface || !$constraint instanceof ActivityParticipantsConstraint) {
      return;
    }
    foreach (['source', 'targets', 'assignees'] as $field) {
      $seen = [];
      foreach ($value->get($field) as $delta => $item) {
        if ($item->isEmpty()) {
          continue;
        }
        $contact = $item->get('entity')->getValue();
        if (!$contact || $contact->isNew() || !$contact->access('view', $this->currentUser)) {
          $this->context->buildViolation($constraint->inaccessible)
            ->atPath("$field.$delta.target_id")->addViolation();
        }
        if (isset($seen[$item->get('target_id')->getValue()])) {
          $this->context->buildViolation($constraint->duplicate)
            ->atPath("$field.$delta.target_id")->addViolation();
        }
        $seen[$item->get('target_id')->getValue()] = TRUE;
      }
    }
  }

}
