<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Plugin\views\filter;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\InOperator;
use Drupal\views\Plugin\views\query\Sql;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Resolves status categories to configuration IDs before executing SQL.
 */
#[ViewsFilter('crm_activity_status_category')]
class StatusCategory extends InOperator {

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getValueOptions() {
    return $this->valueOptions = [
      'incomplete' => $this->t('Incomplete'),
      'completed' => $this->t('Completed'),
      'cancelled' => $this->t('Cancelled'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    if (!$this->query instanceof Sql) {
      return;
    }
    $this->ensureMyTable();
    $statuses = $this->entityTypeManager->getStorage('crm_activity_status')
      ->loadByProperties(['category' => (array) $this->value]);
    $operator = $this->operator === 'not in' ? 'NOT IN' : 'IN';
    if (!$statuses) {
      $this->query->addWhereExpression($this->options['group'], $operator === 'IN' ? '1 = 0' : '1 = 1');
      return;
    }
    $this->query->addWhere($this->options['group'], $this->tableAlias . '.status', array_keys($statuses), $operator);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    $tags = $this->entityTypeManager->getDefinition('crm_activity_status')->getListCacheTags();
    return array_merge(parent::getCacheTags(), $tags);
  }

}
