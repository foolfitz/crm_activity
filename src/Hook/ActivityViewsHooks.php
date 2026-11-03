<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Hook;

use Drupal\Core\Config\ConfigInstallerInterface;
use Drupal\Core\Config\FileStorage;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\views\ViewExecutable;
use Drupal\views\Plugin\views\cache\CachePluginBase;
use Drupal\views\Plugin\views\query\QueryPluginBase;
use Drupal\views\Plugin\views\query\Sql;

/**
 * Installs the optional activity view when Views is enabled later.
 */
final class ActivityViewsHooks {

  /**
   * Constructs optional configuration hooks.
   */
  public function __construct(
    private readonly ConfigInstallerInterface $configInstaller,
    private readonly ModuleExtensionList $moduleList,
  ) {}

  /**
   * Implements hook_modules_installed().
   */
  #[Hook('modules_installed')]
  public function installed(array $modules): void {
    if (in_array('views', $modules, TRUE)) {
      $storage = new FileStorage($this->moduleList->getPath('crm_activity') . '/config/optional');
      $this->configInstaller->installOptionalConfig($storage, ['module' => 'views']);
    }
  }

  /**
   * Implements hook_views_pre_view().
   */
  #[Hook('views_pre_view')]
  public function preView(ViewExecutable $view, string $display_id, array &$args): void {
    if ($view->storage->get('base_table') === 'crm_activity') {
      // Permission grants have no shared cache invalidation contract in CRM.
      $view->display_handler->overrideOption('cache', ['type' => 'none', 'options' => []]);
    }
  }

  /**
   * Implements hook_views_query_alter().
   */
  #[Hook('views_query_alter')]
  public function queryAlter(ViewExecutable $view, QueryPluginBase $query): void {
    if ($query instanceof Sql && $this->usesActivities($view)) {
      $view->display_handler->overrideOption('cache', ['type' => 'none', 'options' => []]);
      if (empty($query->options['disable_sql_rewrite'])) {
        $query->addTag('crm_activity_access');
      }
    }
  }

  /**
   * Implements hook_views_post_render().
   */
  #[Hook('views_post_render')]
  public function postRender(ViewExecutable $view, array &$output, CachePluginBase $cache): void {
    if ($this->usesActivities($view)) {
      $output['#cache']['max-age'] = 0;
      $output['#cache']['contexts'][] = 'user';
    }
  }

  /**
   * Detects activity base tables and joins from other entity-based Views.
   */
  private function usesActivities(ViewExecutable $view): bool {
    if ($view->storage->get('base_table') === 'crm_activity') {
      return TRUE;
    }
    if ($view->query instanceof Sql) {
      foreach ($view->query->getTableQueue() as $table) {
        if (in_array($table['table'], ['crm_activity', 'crm_activity_revision'], TRUE)) {
          return TRUE;
        }
      }
    }
    return FALSE;
  }

}
