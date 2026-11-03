<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Checks new references rather than only the entity's original access.
 */
final class CaseReferencesConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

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
    if (!$value instanceof ContentEntityInterface || !$constraint instanceof CaseReferencesConstraint) {
      return;
    }
    $fields = $value->getEntityTypeId() === 'crm_activity' ? ['case'] : ['contact_id', 'owner'];
    foreach ($fields as $field) {
      if ($field !== 'contact_id' && $value->get($field)->isEmpty()) {
        continue;
      }
      $reference = $value->get($field)->entity;
      if (!$reference || $reference->isNew() || !$reference->access('view', $this->currentUser)) {
        $this->context->buildViolation($constraint->inaccessible)->atPath("$field.0.target_id")->addViolation();
      }
    }
  }

}
