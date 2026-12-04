# CRM Activity

CRM Activity records interactions and tasks involving Drupal CRM contacts.
A scheduled activity is a task; a completed activity is interaction history.
This is an experimental project maintained independently of the CRM project. It
does not require CRM Case and has no connection to the ActivityPub protocol.

Requirements: Drupal 11.3 or later in the Drupal 11 series, PHP 8.3, and
CRM 1.0.0-beta14 or later. Drupal 12 support has not been verified.

## Installation

This project has not been published to a package registry. Place this checkout in
`web/modules/custom/crm_activity` in a Composer-managed Drupal site. Install CRM
and its dependencies with Composer, then enable the module:

```sh
composer require 'drupal/crm:^1.0.0-beta14'
drush en crm_activity
drush cr
```

The module requires CRM, Datetime, Options, and Text. Views and Field UI are
optional. Enable Views to install the **My open activities** page. Both module
installation orders are supported. Back up existing sites before installation.

## Working with activities

Open `/crm/activity` to add, view, edit, or delete activities. Contacts have an
**Activities** tab at `/crm/contact/{id}/activity`, showing activities in which
they appear as a source, target, or assignee. Lists contain 25 items per page.

Each activity has a subject, date, status, and at least one target contact.
Optional fields include details, duration in minutes, medium, source, assignees,
and priority. Dates are stored in UTC and rendered in the user's time zone.
An empty duration means unknown; zero is a valid duration.

The source defaults to the current user's mapped contact when that contact is
viewable. No contact or mapping is created automatically. The author is the
Drupal user who created the activity, independently of its source contact.

Default types are Phone call, Meeting, Email, and Task. Manage them at
`/admin/structure/crm/activity-types`. Field UI can add fields and configure
forms and displays per type. Statuses and media are managed at
`/admin/structure/crm/activity-statuses` and
`/admin/structure/crm/activity-media`.

Status categories are `incomplete`, `completed`, and `cancelled`. Custom statuses
must use one of these categories. The module permits direct status changes; it
does not implement a workflow state machine. Cancel an activity to retain its
history. Deleting an activity permanently removes it and its revisions.

Activity types, statuses, and media cannot be deleted while referenced by any
current or historical activity. Removing a contact does not delete activities;
an activity with a missing participant becomes inaccessible until repaired by a
trusted maintenance process.

## Permissions and data access

Grant the activity view/create/edit/delete permissions and the appropriate CRM
contact view permissions. Each operation also has activity-type permissions.
**Administer CRM activity settings** manages configuration only. CRM's
**Administer CRM** permission covers both configuration and content.

Viewing, editing, or deleting an activity requires view access to **every**
participant, in addition to the corresponding activity permission. Label access
uses the same rule. Missing references and activities with no targets are denied
even to CRM administrators. Editing an activity does not require permission to
edit its contacts. Submitted participants are validated again after edits.

Participant widgets and formatters check contact `view` access, because CRM's
separate `view label` permission does not always follow full view permission.
The `generated`, author, and revision metadata fields cannot be edited through
entity field access. Trusted PHP code can set these fields.

Entity queries with `accessCheck(TRUE)` and Views use SQL filtering before
counting or paging. Filtering covers global permissions, bundle permissions,
user mappings, and CRM grants. `accessCheck(FALSE)` deliberately bypasses it and
is appropriate only for trusted internal work.

CRM's SQL access service cannot translate arbitrary third-party PHP entity
access hooks. Sites adding such hooks must implement corresponding SQL access
conditions as well. Additional PHP checks in the built-in list are a final
display safeguard, not a substitute for query-level filtering.

Activity access results, entity render caching, and activity Views result/output
caching are conservative because CRM's grant writers do not share a cache
invalidation contract. Views cache configuration is overridden at runtime for
Views that use or join activity tables. After changing grants within one PHP request, reset the
contact and activity access handlers before rechecking access, as with other
Drupal entity access caches.

## Views

The entity exposes its fields and contact relationships to Views. Two additional
filters are available:

- **Status category** resolves selected categories to status configuration IDs.
- **Assigned to current contact** resolves the logged-in user's contact mapping.

`/crm/activity/my-open` uses both filters to show incomplete assignments in date
order. It requires `view any crm activity`; sites using only type-specific
permissions can change the View's page access setting. SQL activity access still
applies. Without a mapping, the positive current-contact filter matches nothing.
The collection links to this page when its route exists and access is allowed.

Keep **Disable SQL rewriting** turned off. Disabling it bypasses entity query
access, including CRM Activity's participant checks. Treat that Views setting as
a trusted administrator operation. Revision-based Views are not exposed in this
release.

## HTTP API

Core JSON:API exposes activities at `/jsonapi/crm_activity/{bundle}`. Enable
writes in the JSON:API settings if clients need to create or update activities.
For REST, enable core RESTful Web Services and configure the
`entity:crm_activity` resource with the required methods, formats, and
authentication. Both transports enforce activity permissions and require view
access to every participant. They validate participant references on writes.

The `generated` and `uid` fields are read-only over HTTP. For a new activity,
the authenticated user's ID is recorded as the author.

With the default JSON:API filter access rules, participant filters such as
`targets.id` and `source.id` return empty collections for users without
**Administer CRM**, even when they can read activities in the unfiltered
collection. JSON:API activity collections use `max-age: 0`, including when
the result is empty. This reflects changes to contact grants and mappings on
the next request at the cost of recalculating rows and any enabled count.
Dynamic Page Cache honors that max-age; core's Internal Page Cache for
anonymous requests does not. Do not grant activity and contact view
permissions to anonymous users while Internal Page Cache is enabled.

## PHP API

Use injected entity storage in services. The following procedural example
assumes an existing, viewable contact ID and a user with create permission:

```php
$manager = \Drupal::entityTypeManager();
$access = $manager->getAccessControlHandler('crm_activity');
if (!$access->createAccess('task')) {
  throw new \RuntimeException('Activity creation is not allowed.');
}
$activity = $manager->getStorage('crm_activity')->create([
  'type' => 'task',
  'subject' => 'Follow up with the client',
  'activity_date' => '2026-11-04T01:00:00',
  'targets' => [$contact_id],
  'assignees' => [$contact_id],
  'status' => 'scheduled',
]);
$violations = $activity->validate();
if ($violations->count()) {
  throw new \InvalidArgumentException((string) $violations);
}
$activity->save();
```

`save()` does not call `validate()` or enforce the caller's entity permissions.
Validate and check access in custom importers and API integrations.

An ordinary save updates the current revision. To retain an additional version,
call `setNewRevision(TRUE)` before saving. Revision browsing and reverting are
not provided. The optional Case integration marks its transition records as
`generated`; the base module does not generate plans or reset this flag after
manual edits.

## Development and testing

Run checks from a Drupal site containing this module and its dependencies:

```sh
vendor/bin/phpunit -c web/core web/modules/custom/crm_activity
vendor/bin/phpcs --standard=web/modules/custom/crm_activity/phpcs.xml.dist web/modules/custom/crm_activity
cd web/modules/custom/crm_activity
/path/to/site/vendor/bin/phpstan clear-result-cache
/path/to/site/vendor/bin/phpstan analyze . --autoload-file=/path/to/site/vendor/autoload.php --no-progress
```

PHPUnit needs `SIMPLETEST_DB` and `SIMPLETEST_BASE_URL`, Drupal core development
dependencies, and a writable browser output directory. Use a dedicated test
site. Install CRM Case (the development dependency) to run the optional integration
tests. The tests exercise actual database queries, revisions, HTTP forms and
APIs, Navigation, Views installation orders, and participant access boundaries.

The GitLab CI configuration uses Drupal's contrib templates. It is prepared for
a possible drupal.org repository; no remote pipeline has been run yet. Validation
reports and the implementation specification are kept outside this repository.

## Optional case integration

Enable [CRM Activity Case](modules/crm_activity_case/README.md) to link activities
to cases and record successfully saved workflow transitions. It adds case/client
and owner access checks, SQL filtering, case timelines, and reference retention.
It does not modify the CRM or CRM Case source repositories. Read its access and
uninstall policies before enabling it on existing case data.

## AI assistance

This project is developed with substantial help from AI coding assistants,
including OpenAI Codex and Anthropic Claude Code. They generated most of the
code, tests, and documentation under the maintainer's direction. Changes are
checked with the automated tests, PHPCS, and PHPStan described above.

## Future scope

Plans, sequences, notifications, imports, and revision UI are separate future
work.
