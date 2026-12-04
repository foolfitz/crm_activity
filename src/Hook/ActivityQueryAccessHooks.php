<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Hook;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Database\Query\ConditionInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\crm\Service\ContactAccessQueryAlterInterface;

/**
 * Filters SQL results before counting, paging, or rendering activities.
 */
final class ActivityQueryAccessHooks {

  /**
   * Constructs the activity query access hooks.
   */
  public function __construct(
    private readonly Connection $database,
    private readonly AccountProxyInterface $currentUser,
    private readonly EntityTypeBundleInfoInterface $bundleInfo,
    private readonly ContactAccessQueryAlterInterface $contactAccess,
    private readonly RendererInterface $renderer,
  ) {}

  /**
   * Implements hook_query_crm_activity_access_alter().
   */
  #[Hook('query_crm_activity_access_alter')]
  public function alter(AlterableInterface $query): void {
    if (!$query instanceof SelectInterface) {
      return;
    }

    // Empty collections have no entity access result to carry cacheability.
    // Bubble the query's policy for JSON:API, including its separate count.
    if ($this->renderer->hasRenderContext()) {
      $build = ['#cache' => ['contexts' => ['user'], 'max-age' => 0]];
      $this->renderer->render($build);
    }

    $bases = [];
    foreach ($query->getTables() as $alias => $table) {
      if ($table['table'] === 'crm_activity_revision') {
        // Revision browsing has no access contract in this release.
        $query->where('1 = 0');
        return;
      }
      if ($table['table'] === 'crm_activity') {
        $bases[$alias] = $table['join type'] ?? NULL;
      }
    }
    if (!$bases) {
      // A malformed tagged query must never silently expose activity data.
      $query->where('1 = 0');
      return;
    }
    foreach ($bases as $base => $join_type) {
      if (in_array($join_type, ['LEFT', 'LEFT OUTER'], TRUE)) {
        // Keep unmatched rows and filter out unreadable joined activities.
        $allowed = $query->andConditionGroup();
        $this->apply($allowed, $base);
        $query->condition($query->orConditionGroup()
          ->isNull("$base.id")
          ->condition($allowed));
      }
      else {
        $this->apply($query, $base);
      }
    }
  }

  /**
   * Restricts one activity table, including aliases added by relationships.
   */
  private function apply(ConditionInterface $query, string $base): void {
    if (!$this->currentUser->hasPermission('administer crm') && !$this->currentUser->hasPermission('view any crm activity')) {
      $allowed = [];
      foreach (array_keys($this->bundleInfo->getBundleInfo('crm_activity')) as $bundle) {
        if ($this->currentUser->hasPermission("view any $bundle crm activity")) {
          $allowed[] = $bundle;
        }
      }
      if (!$allowed) {
        $query->where('1 = 0');
        return;
      }
      $query->condition("$base.type", $allowed, 'IN');
    }

    $visible = $this->database->select('crm_contact', 'visible_contact')->fields('visible_contact', ['id']);
    $this->contactAccess->apply($visible, 'visible_contact.id', 'visible_contact.type');
    $query->condition($query->orConditionGroup()
      ->isNull("$base.source")
      ->condition("$base.source", clone $visible, 'IN'));

    foreach (['targets', 'assignees'] as $field) {
      $refs = $this->database->select('crm_activity__' . $field, 'participant')
        ->fields('participant', ['entity_id'])
        ->condition('participant.deleted', 0);
      if ($field === 'targets') {
        // Invalid records created without validation must remain invisible.
        $query->condition("$base.id", clone $refs, 'IN');
      }
      $refs->condition("participant.{$field}_target_id", clone $visible, 'NOT IN');
      $query->condition("$base.id", $refs, 'NOT IN');
    }
  }

}
