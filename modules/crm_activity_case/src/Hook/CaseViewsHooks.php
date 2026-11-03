<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\views\ViewExecutable;
use Drupal\views\Plugin\views\cache\CachePluginBase;
use Drupal\views\Plugin\views\query\QueryPluginBase;
use Drupal\views\Plugin\views\query\Sql;

/**
 * Protects case-based Views and relationships from other base tables.
 */
final class CaseViewsHooks {

  /**
   * Implements hook_views_pre_view().
   */
  #[Hook('views_pre_view')]
  public function preView(ViewExecutable $view, string $display_id, array &$args): void {
    if ($this->usesCases($view)) {
      $view->display_handler->overrideOption('cache', ['type' => 'none', 'options' => []]);
    }
  }

  /**
   * Implements hook_views_query_alter().
   */
  #[Hook('views_query_alter')]
  public function queryAlter(ViewExecutable $view, QueryPluginBase $query): void {
    if ($query instanceof Sql && $this->usesCases($view)) {
      $view->display_handler->overrideOption('cache', ['type' => 'none', 'options' => []]);
      if (empty($query->options['disable_sql_rewrite'])) {
        $query->addTag('crm_case_access');
      }
    }
  }

  /**
   * Implements hook_views_post_render().
   */
  #[Hook('views_post_render')]
  public function postRender(ViewExecutable $view, array &$output, CachePluginBase $cache): void {
    if ($this->usesCases($view)) {
      $output['#cache']['max-age'] = 0;
      $output['#cache']['contexts'][] = 'user';
    }
  }

  /**
   * Detects cases, internal logs, and their SQL relationships.
   */
  private function usesCases(ViewExecutable $view): bool {
    $tables = ['crm_case', 'crm_case_revision', 'crm_case_activity'];
    if (in_array($view->storage->get('base_table'), $tables, TRUE)) {
      return TRUE;
    }
    if ($view->query instanceof Sql) {
      foreach ($view->query->getTableQueue() as $table) {
        if (in_array($table['table'], $tables, TRUE)) {
          return TRUE;
        }
      }
    }
    return FALSE;
  }

}
