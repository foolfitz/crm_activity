<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Plugin\views\filter;

use Drupal\Core\Session\AccountProxyInterface;
use Drupal\crm\Service\UserContactMappingInterface;
use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\BooleanOperator;
use Drupal\views\Plugin\views\query\Sql;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Filters assignments through the current user's CRM contact mapping.
 */
#[ViewsFilter('crm_activity_current_assignee')]
class CurrentAssignee extends BooleanOperator {

  /**
   * The mapping service.
   */
  protected UserContactMappingInterface $mapping;

  /**
   * The current user.
   */
  protected AccountProxyInterface $account;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->mapping = $container->get('crm.user_contact_mapping');
    $instance->account = $container->get('current_user');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    if (!$this->query instanceof Sql) {
      return;
    }
    $this->ensureMyTable();
    $id = $this->account->isAuthenticated() ? $this->mapping->getContactIdFromUserId($this->account->id()) : NULL;
    if (!$id) {
      $this->query->addWhereExpression($this->options['group'], $this->value ? '1 = 0' : '1 = 1');
      return;
    }
    $assigned = $this->query->getConnection()->select('crm_activity__assignees', 'assigned')
      ->fields('assigned', ['entity_id'])
      ->condition('assigned.deleted', 0)
      ->condition('assigned.assignees_target_id', $id);
    $condition = $this->query->getConnection()->condition('AND')
      ->condition($this->tableAlias . '.id', $assigned, $this->value ? 'IN' : 'NOT IN');
    // @phpstan-ignore argument.type (Views accepts conditions; its PHPDoc only lists strings.)
    $this->query->addWhere($this->options['group'], $condition);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return array_merge(parent::getCacheContexts(), ['user']);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    return 0;
  }

}
