<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Hook;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\crm\Service\ContactAccessQueryAlterInterface;

/**
 * Keeps case SQL queries consistent with entity access, before paging.
 */
final class CaseQueryHooks {

  /**
   * Constructs case query access hooks.
   */
  public function __construct(
    private readonly Connection $database,
    private readonly AccountProxyInterface $currentUser,
    private readonly ContactAccessQueryAlterInterface $contactAccess,
  ) {}

  /**
   * Builds a subquery of readable cases, including client and owner checks.
   */
  public function visibleCases(): SelectInterface {
    $query = $this->database->select('crm_case', 'visible_case')->fields('visible_case', ['id']);
    $this->apply($query, 'visible_case');
    return $query;
  }

  /**
   * Implements hook_query_crm_case_access_alter().
   */
  #[Hook('query_crm_case_access_alter')]
  #[Hook('query_crm_case_activity_access_alter')]
  public function alter(AlterableInterface $query): void {
    if (!$query instanceof SelectInterface) {
      return;
    }
    $found = FALSE;
    foreach ($query->getTables() as $alias => $table) {
      if ($table['table'] === 'crm_case_revision') {
        $query->where('1 = 0');
        return;
      }
      if ($table['table'] === 'crm_case') {
        $found = TRUE;
        if (in_array($table['join type'] ?? NULL, ['LEFT', 'LEFT OUTER'], TRUE)) {
          $query->condition($query->orConditionGroup()
            ->isNull("$alias.id")
            ->condition("$alias.id", $this->visibleCases(), 'IN'));
        }
        else {
          $this->apply($query, $alias);
        }
      }
      if ($table['table'] === 'crm_case_activity') {
        $found = TRUE;
        if (!$this->currentUser->hasPermission('administer crm')) {
          $query->where('1 = 0');
        }
        $query->condition("$alias.case_id", $this->visibleCases(), 'IN');
      }
    }
    if (!$found) {
      $query->where('1 = 0');
    }
  }

  /**
   * Implements hook_query_crm_activity_access_alter().
   */
  #[Hook('query_crm_activity_access_alter')]
  public function activityAlter(AlterableInterface $query): void {
    if ($query instanceof SelectInterface) {
      foreach ($query->getTables() as $alias => $table) {
        if ($table['table'] === 'crm_activity') {
          $query->condition($query->orConditionGroup()
            ->isNull("$alias.case")
            ->condition("$alias.case", $this->visibleCases(), 'IN'));
        }
      }
    }
  }

  /**
   * Applies permissions and contact visibility to one case table alias.
   */
  private function apply(SelectInterface $query, string $alias): void {
    if (!$this->currentUser->hasPermission('view crm case') && !$this->currentUser->hasPermission('administer crm')) {
      $query->where('1 = 0');
      return;
    }
    $contacts = $this->database->select('crm_contact', 'case_contact')->fields('case_contact', ['id']);
    $this->contactAccess->apply($contacts, 'case_contact.id', 'case_contact.type');
    $query->condition("$alias.contact_id", clone $contacts, 'IN');
    $query->condition($query->orConditionGroup()
      ->isNull("$alias.owner")
      ->condition("$alias.owner", $contacts, 'IN'));
  }

}
