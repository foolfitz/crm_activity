<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Functional;

use Drupal\Core\Entity\EntityInterface;

/**
 * Builds transport documents and checks persisted activity revisions.
 */
abstract class ActivityTransportWriteTestBase extends ActivityTransportTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['crm_activity_transport_test'];

  /**
   * Encodes scalar fields and references for either core transport.
   */
  protected function activityDocument(string $format, string $bundle, array $attributes, array $references, ?string $uuid = NULL): array {
    if ($format === self::REST) {
      $document = ['type' => [['target_id' => $bundle]]];
      foreach ($attributes as $name => $value) {
        $document[$name] = [['value' => $value]];
      }
      foreach ($references as $name => $entities) {
        $document[$name] = array_map(static fn (EntityInterface $entity): array => ['target_id' => $entity->id()], is_array($entities) ? $entities : [$entities]);
      }
      return $document;
    }

    $resource = ['type' => 'crm_activity--' . $bundle];
    if ($uuid !== NULL) {
      $resource['id'] = $uuid;
    }
    if ($attributes !== []) {
      $resource['attributes'] = $attributes;
    }
    foreach ($references as $name => $entities) {
      $resource['relationships'][$name]['data'] = is_array($entities)
        ? array_map($this->identifier(...), $entities)
        : $this->identifier($entities);
    }
    return ['data' => $resource];
  }

  /**
   * Builds a JSON:API relationship identifier from a test fixture.
   */
  private function identifier(EntityInterface $entity): array {
    return [
      'type' => $entity->getEntityTypeId() . '--' . $entity->bundle(),
      'id' => $entity->uuid(),
    ];
  }

  /**
   * Captures save calls and all persisted activity revisions.
   */
  protected function activitySnapshot(): array {
    $state = $this->container->get('state');
    $state->resetCache();
    $storage = $this->activityStorage();
    $storage->resetCache();
    $revisions = $storage->getQuery()->allRevisions()->accessCheck(FALSE)->sort('revision_id')->execute();
    return [
      'saves' => $state->get('crm_activity_transport_test.saves', 0),
      'revisions' => array_map(static fn (EntityInterface $revision): array => $revision->toArray(), $storage->loadMultipleRevisions(array_keys($revisions))),
    ];
  }

}
