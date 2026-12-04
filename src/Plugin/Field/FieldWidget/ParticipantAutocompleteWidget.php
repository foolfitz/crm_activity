<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Plugin\Field\FieldWidget;

use Drupal\Component\Utility\Tags;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\Plugin\Field\FieldWidget\EntityReferenceAutocompleteWidget;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Uses full contact view access when preparing participant default labels.
 */
#[FieldWidget(
  id: 'crm_activity_participant_autocomplete',
  label: new TranslatableMarkup('Activity participant autocomplete'),
  field_types: ['entity_reference'],
)]
class ParticipantAutocompleteWidget extends EntityReferenceAutocompleteWidget {

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state) {
    $element = parent::formElement($items, $delta, $element, $form, $form_state);
    $contact = $element['target_id']['#default_value'];
    if ($contact) {
      $access = $contact->access('view', NULL, TRUE);
      CacheableMetadata::createFromObject($access)->addCacheableDependency($contact)->applyTo($element);
      if ($access->isAllowed()) {
        $element['target_id']['#default_value'] = Tags::encode($contact->label() . ' (' . $contact->id() . ')');
        $element['target_id']['#process_default_value'] = FALSE;
      }
      else {
        // Core uses label access when processing an entity as a default value.
        $element['target_id']['#default_value'] = NULL;
      }
    }
    return $element;
  }

}
