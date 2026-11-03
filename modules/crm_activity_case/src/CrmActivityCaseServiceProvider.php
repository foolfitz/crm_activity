<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\crm_activity_case\Service\TransitionWorkflowManager;
use Drupal\crm_activity_case\Service\TransitionRecorder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Extends the existing workflow service while retaining its public aliases.
 */
class CrmActivityCaseServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    $container->getDefinition('crm_case.workflow_manager')
      ->setClass(TransitionWorkflowManager::class)
      ->addArgument(new Reference(TransitionRecorder::class));
  }

}
