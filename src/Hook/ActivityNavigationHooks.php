<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Hook;

use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\crm\Hook\NavigationHooks;

/**
 * Preserves contact activity tabs when Navigation hides local task blocks.
 */
final class ActivityNavigationHooks {

  /**
   * Constructs the navigation hooks.
   */
  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly RouteMatchInterface $routeMatch,
  ) {}

  /**
   * Implements hook_block_build_local_tasks_block_alter().
   */
  #[Hook('block_build_local_tasks_block_alter', order: new OrderAfter(['crm', 'navigation']))]
  public function build(array &$build, BlockPluginInterface $block): void {
    if ($this->moduleHandler->moduleExists('navigation') && $this->routeMatch->getRouteName() === 'crm_activity.contact') {
      unset($build['#access']);
    }
  }

  /**
   * Implements hook_block_view_local_tasks_block_alter().
   */
  #[Hook('block_view_local_tasks_block_alter', order: new OrderAfter(['crm', 'navigation']))]
  public function view(array &$build, BlockPluginInterface $block): void {
    if ($this->moduleHandler->moduleExists('navigation') && $this->routeMatch->getRouteName() === 'crm_activity.contact') {
      $build['#pre_render'][] = [NavigationHooks::class, 'mergeSecondaryIntoPrimary'];
    }
  }

}
