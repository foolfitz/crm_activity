<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Permission;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Builds permissions for each configured activity type.
 */
final class ActivityPermissions implements ContainerInjectionInterface {

  use StringTranslationTrait;

  /**
   * Constructs the permission provider.
   */
  public function __construct(private readonly EntityTypeManagerInterface $entityTypeManager) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('entity_type.manager'));
  }

  /**
   * Returns bundle permissions.
   */
  public function permissions(): array {
    $permissions = [];
    foreach ($this->entityTypeManager->getStorage('crm_activity_type')->loadMultiple() as $type) {
      foreach (['view', 'create', 'edit', 'delete'] as $operation) {
        $key = $operation === 'create' ? "create {$type->id()} crm activity" : "$operation any {$type->id()} crm activity";
        $permissions[$key] = [
          'title' => $this->t('@operation %type activities', [
            '@operation' => ucfirst($operation),
            '%type' => $type->label(),
          ]),
          'dependencies' => [$type->getConfigDependencyKey() => [$type->getConfigDependencyName()]],
        ];
      }
    }
    return $permissions;
  }

}
