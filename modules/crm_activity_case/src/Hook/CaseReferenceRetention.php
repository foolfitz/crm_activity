<?php

declare(strict_types=1);

namespace Drupal\crm_activity_case\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleUninstallValidatorInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\crm_case\Entity\CrmCaseInterface;

/**
 * Retains linked cases and integration fields until history is handled.
 */
final class CaseReferenceRetention implements ModuleUninstallValidatorInterface {

  use StringTranslationTrait;

  /**
   * Constructs the retention policy.
   */
  public function __construct(private readonly EntityTypeManagerInterface $entityTypeManager) {}

  /**
   * Checks current and historical activity references without access filtering.
   */
  public function hasReferences(?int $case_id = NULL): bool {
    $query = $this->entityTypeManager->getStorage('crm_activity')->getQuery()
      ->allRevisions()->accessCheck(FALSE)->exists('case')->range(0, 1);
    if ($case_id !== NULL) {
      $query->condition('case', $case_id);
    }
    return (bool) $query->execute();
  }

  /**
   * Implements hook_crm_case_access().
   */
  #[Hook('crm_case_access')]
  public function access(CrmCaseInterface $case, string $operation): AccessResult {
    return AccessResult::forbiddenIf($operation === 'delete' && $this->hasReferences((int) $case->id()))
      ->addCacheTags(['crm_activity_list'])->setCacheMaxAge(0);
  }

  /**
   * Implements hook_crm_case_predelete().
   */
  #[Hook('crm_case_predelete')]
  public function predelete(CrmCaseInterface $case): void {
    if ($this->hasReferences((int) $case->id())) {
      throw new EntityStorageException('Cases referenced by activities or activity revisions cannot be deleted.');
    }
  }

  /**
   * {@inheritdoc}
   */
  public function validate($module): array {
    return $module === 'crm_activity_case' && $this->hasReferences()
      ? [(string) $this->t('Activities or their revisions still reference cases')]
      : [];
  }

}
