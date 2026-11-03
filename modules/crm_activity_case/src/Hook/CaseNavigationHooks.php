<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Hook;

use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\Routing\RouteMatchInterface;

/**
 * Keeps the case's primary tabs available when Navigation is enabled.
 */
final class CaseNavigationHooks {

  /**
   * Constructs the case navigation hooks.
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
    $route = $this->routeMatch->getRouteName();
    if ($this->moduleHandler->moduleExists('navigation') && in_array($route, [
      'entity.crm_case.canonical', 'entity.crm_case.edit_form', 'entity.crm_case.delete_form',
      'crm_activity_case.timeline',
    ], TRUE)) {
      unset($build['#access']);
    }
  }

}
