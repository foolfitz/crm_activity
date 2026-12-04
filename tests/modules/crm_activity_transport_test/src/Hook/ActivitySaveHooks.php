<?php

declare(strict_types=1);

namespace Drupal\crm_activity_transport_test\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\State\StateInterface;

/**
 * Records activity saves even when the submitted field values are unchanged.
 */
final class ActivitySaveHooks {

  /**
   * Constructs the save counter.
   */
  public function __construct(private readonly StateInterface $state) {}

  /**
   * Implements hook_crm_activity_presave().
   */
  #[Hook('crm_activity_presave')]
  public function presave(): void {
    $key = 'crm_activity_transport_test.saves';
    $this->state->set($key, $this->state->get($key, 0) + 1);
  }

}
