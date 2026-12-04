<?php

declare(strict_types=1);

namespace Drupal\Tests\crm_activity\Functional;

use Drupal\Core\Entity\ContentEntityStorageInterface;
use Drupal\crm\Entity\ContactInterface;
use Drupal\crm_activity\Entity\ActivityInterface;
use Drupal\rest\RestResourceConfigInterface;
use Drupal\Tests\BrowserTestBase;
use Drupal\user\UserInterface;
use GuzzleHttp\RequestOptions;

/**
 * Shares the isolated HTTP setup for Activity and Case transport tests.
 */
abstract class ActivityTransportTestBase extends BrowserTestBase {

  protected const JSON_API = 'application/vnd.api+json';
  protected const REST = 'application/json';
  private const PASSWORD = 'crm-activity-test-password';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['crm_activity', 'jsonapi', 'rest', 'serialization', 'basic_auth'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->config('jsonapi.settings')->set('read_only', FALSE)->save();
    $this->container->get('entity_type.manager')->getStorage('rest_resource_config')->create([
      'id' => 'entity.crm_activity',
      'granularity' => RestResourceConfigInterface::RESOURCE_GRANULARITY,
      'configuration' => [
        'methods' => ['GET', 'POST', 'PATCH', 'DELETE'],
        'formats' => ['json'],
        'authentication' => ['basic_auth'],
      ],
      'status' => TRUE,
    ])->save();
    $this->rebuildAll();
  }

  /**
   * Creates an authenticated test account with explicit permissions.
   */
  protected function apiUser(array $permissions): UserInterface {
    return $this->drupalCreateUser($permissions, values: ['pass' => self::PASSWORD]);
  }

  /**
   * Sends a real HTTP request and checks its status before decoding JSON.
   *
   * @phpstan-impure
   */
  protected function apiRequest(UserInterface $account, string $method, string $path, string $format, int|array $expected, array $query = [], ?array $body = NULL): array {
    $this->prepareRequest();
    if ($format === self::REST) {
      $query['_format'] = 'json';
    }
    $options = [
      RequestOptions::AUTH => [$account->getAccountName(), self::PASSWORD],
      RequestOptions::HEADERS => ['Accept' => $format],
      RequestOptions::HTTP_ERRORS => FALSE,
      RequestOptions::ALLOW_REDIRECTS => FALSE,
    ];
    if ($body !== NULL) {
      $options[RequestOptions::HEADERS]['Content-Type'] = $format;
      $options[RequestOptions::JSON] = $body;
    }
    $response = $this->getHttpClient()->request($method, $this->buildUrl($path, ['query' => $query]), $options);
    $contents = (string) $response->getBody();
    $this->assertContains($response->getStatusCode(), (array) $expected, "$method $path: $contents");
    return $contents === '' ? [] : json_decode($contents, TRUE, flags: JSON_THROW_ON_ERROR);
  }

  /**
   * Saves a contact fixture with a stable label.
   */
  protected function createContact(string $type, string $label): ContactInterface {
    /** @var \Drupal\crm\Entity\ContactInterface $contact */
    $contact = $this->container->get('entity_type.manager')->getStorage('crm_contact')->create([
      'type' => $type,
      'status' => TRUE,
      ...($type === 'person' ? ['full_name' => ['given' => $label]] : ['name' => $label]),
    ]);
    $contact->save();
    return $contact;
  }

  /**
   * Returns activity storage for fixture creation and persisted assertions.
   */
  protected function activityStorage(): ContentEntityStorageInterface {
    /** @var \Drupal\Core\Entity\ContentEntityStorageInterface $storage */
    $storage = $this->container->get('entity_type.manager')->getStorage('crm_activity');
    return $storage;
  }

  /**
   * Saves an activity fixture with required fields.
   */
  protected function createActivity(array $values): ActivityInterface {
    /** @var \Drupal\crm_activity\Entity\ActivityInterface $activity */
    $activity = $this->activityStorage()->create($values + [
      'type' => 'task',
      'subject' => 'Follow up',
      'activity_date' => '2026-11-04T01:00:00',
    ]);
    $activity->save();
    return $activity;
  }

}
