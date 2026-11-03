<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case_test\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\State\StateInterface;

/**
 * Injects failures before and after the case transition activity is stored.
 */
final class FailureHooks {

  /**
   * Constructs fault injection hooks.
   */
  public function __construct(private readonly StateInterface $state) {}

  /**
   * Implements hook_crm_case_presave().
   */
  #[Hook('crm_case_presave')]
  public function before(): void {
    if ($this->state->get('crm_activity_case_test.failure') === 'before') {
      throw new \RuntimeException('Injected failure before saving the case.');
    }
  }

  /**
   * Implements hook_crm_case_update().
   */
  #[Hook('crm_case_update', order: new OrderAfter(['crm_activity_case']))]
  public function after(): void {
    if ($this->state->get('crm_activity_case_test.failure') === 'after') {
      throw new \RuntimeException('Injected failure after recording the transition.');
    }
  }

}
