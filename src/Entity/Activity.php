<?php

declare(strict_types=1);

namespace Drupal\crm_activity\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\RevisionableContentEntityBase;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\crm_activity\Access\ActivityAccessControlHandler;
use Drupal\crm_activity\ActivityViewsData;
use Drupal\crm_activity\Storage\ActivityStorageSchema;
use Drupal\crm_activity\Form\ActivityForm;
use Drupal\crm_activity\ListBuilder\ActivityListBuilder;
use Drupal\crm_activity\Routing\ActivityHtmlRouteProvider;

/**
 * Stores a CRM interaction or task, independently of cases.
 */
#[ContentEntityType(
  id: 'crm_activity',
  label: new TranslatableMarkup('Activity'),
  label_collection: new TranslatableMarkup('Activities'),
  label_singular: new TranslatableMarkup('activity'),
  label_plural: new TranslatableMarkup('activities'),
  bundle_label: new TranslatableMarkup('Activity type'),
  handlers: [
    'access' => ActivityAccessControlHandler::class,
    'views_data' => ActivityViewsData::class,
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => ActivityListBuilder::class,
    'form' => ['default' => ActivityForm::class, 'delete' => ContentEntityDeleteForm::class],
    'route_provider' => ['html' => ActivityHtmlRouteProvider::class],
    'storage_schema' => ActivityStorageSchema::class,
  ],
  render_cache: FALSE,
  list_cache_contexts: ['user', 'user.permissions'],
  constraints: ['ActivityParticipants' => []],
  base_table: 'crm_activity',
  revision_table: 'crm_activity_revision',
  admin_permission: 'administer crm',
  entity_keys: [
    'id' => 'id',
    'revision' => 'revision_id',
    'uuid' => 'uuid',
    'bundle' => 'type',
    'label' => 'subject',
  ],
  revision_metadata_keys: [
    'revision_user' => 'revision_uid',
    'revision_created' => 'revision_timestamp',
    'revision_log_message' => 'revision_log',
  ],
  bundle_entity_type: 'crm_activity_type',
  field_ui_base_route: 'entity.crm_activity_type.edit_form',
  links: [
    'collection' => '/crm/activity',
    'add-page' => '/crm/activity/add',
    'add-form' => '/crm/activity/add/{crm_activity_type}',
    'canonical' => '/crm/activity/{crm_activity}',
    'edit-form' => '/crm/activity/{crm_activity}/edit',
    'delete-form' => '/crm/activity/{crm_activity}/delete',
  ],
)]
class Activity extends RevisionableContentEntityBase implements ActivityInterface {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    /** @var \Drupal\Core\Field\BaseFieldDefinition[] $fields */
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['subject'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Subject'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -20])
      ->setDisplayOptions('view', ['type' => 'string', 'label' => 'hidden', 'weight' => -20]);
    $fields['activity_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Activity date'))
      ->setRequired(TRUE)
      ->setSetting('datetime_type', 'datetime')
      ->setDisplayOptions('form', ['type' => 'datetime_default', 'weight' => -15])
      ->setDisplayOptions('view', ['type' => 'datetime_default', 'weight' => -15]);
    $fields['duration'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Duration (minutes)'))
      ->setSetting('min', 0)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 10])
      ->setDisplayOptions('view', ['type' => 'number_integer', 'weight' => 10]);
    $fields['details'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Details'))
      ->setDisplayOptions('form', ['type' => 'text_textarea', 'weight' => 20])
      ->setDisplayOptions('view', ['type' => 'text_default', 'weight' => 20]);
    foreach (['status' => t('Status'), 'medium' => t('Medium')] as $name => $label) {
      $fields[$name] = BaseFieldDefinition::create('entity_reference')
        ->setLabel($label)
        ->setSetting('target_type', 'crm_activity_' . $name)
        ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => -10])
        ->setDisplayOptions('view', [
          'type' => 'entity_reference_label',
          'settings' => ['link' => FALSE],
          'weight' => -10,
        ]);
    }
    $fields['status']->setRequired(TRUE)->setDefaultValue('scheduled');
    foreach (['source' => t('Source'), 'targets' => t('Targets'), 'assignees' => t('Assignees')] as $name => $label) {
      $fields[$name] = BaseFieldDefinition::create('entity_reference')
        ->setLabel($label)
        ->setSetting('target_type', 'crm_contact')
        ->setCardinality($name === 'source' ? 1 : FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED)
        ->setRequired($name === 'targets')
        ->setDisplayOptions('form', ['type' => 'crm_activity_participant_autocomplete', 'weight' => 0])
        ->setDisplayOptions('view', ['type' => 'crm_activity_participant_label', 'weight' => 0]);
    }
    $fields['priority'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Priority'))
      ->setSetting('allowed_values', ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'])
      ->setDefaultValue('normal')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 15])
      ->setDisplayOptions('view', ['type' => 'list_default', 'weight' => 15]);
    $fields['generated'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Automatically generated'))
      ->setDefaultValue(FALSE);
    $fields['uid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Author'))
      ->setSetting('target_type', 'user')
      ->setDefaultValueCallback(static::class . '::defaultAuthor');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    $revisionable = [
      'subject', 'activity_date', 'duration', 'details', 'status', 'medium',
      'source', 'targets', 'assignees', 'priority', 'generated', 'uid', 'created', 'changed',
    ];
    foreach ($revisionable as $name) {
      $fields[$name]->setRevisionable(TRUE);
      if (!in_array($name, ['generated', 'uid', 'created', 'changed'], TRUE)) {
        $fields[$name]->setDisplayConfigurable('form', TRUE)->setDisplayConfigurable('view', TRUE);
      }
    }
    return $fields;
  }

  /**
   * Provides the default author for a new activity.
   */
  public static function defaultAuthor(): array {
    return [\Drupal::currentUser()->id()];
  }

}
