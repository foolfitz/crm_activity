# CRM Activity Case

This optional experimental submodule connects CRM Activity to CRM Case. It adds
an optional case reference, a case Activities tab, and activity records for
successfully saved workflow transitions. CRM Activity remains usable without it.

## Install and use

Back up the site, install CRM Case, and enable the integration:

```sh
composer require 'drupal/crm_case:1.0.x-dev'
drush en crm_activity_case
drush cr
```

The integration has been tested with CRM Case commit `8a5331e`, Drupal 11.4.11,
and CRM 1.0.0-beta14 and the development checkout used in this workspace.
CRM Case is experimental and has no tagged release at this baseline. Recheck
its workflow service and entity definitions when upgrading.

Create a case type at `/admin/structure/crm_case_types`, choosing a CRM Case
workflow, then create a case with a client contact. Case readers can open
`/admin/content/crm/case`. Activities have an optional **Case** autocomplete
field. The case's **Activities** tab at `/crm/case/{id}/activity` lists readable
activities in descending date order, with 25 items per page.

Saving a case form with a different workflow state invokes the workflow manager
and creates a completed **Case transition** activity. The integration corrects
the upstream form's copying of the requested state before the manager runs.
The original internal `crm_case_activity` log remains intact.

## Access and retention

In addition to the existing case operation permission, the user must be able to
view the case's client and its owner, when present. Missing clients or broken
references deny access even to administrators. The client and owner are checked
again when submitted through a form or another validating write path.

A linked activity requires its usual activity permission and full participant
access, plus case view access. Activities without a case retain the base
module's rules. SQL queries, counts, case lists, autocomplete, and Views apply
these restrictions before paging. Optional case relationships retain standalone
activities. Views that use case or internal log tables, including relationships,
have result and output caching disabled. Internal logs retain administrator-only
access. Keep Views SQL rewriting enabled.

Case revision routes and revision-table queries are denied while this module is
enabled. Revisions continue to be stored; a complete historical access contract
is outside this release. Case entity rendering and access grants are not cached
across requests. When changing CRM grants in one PHP request, reset the contact,
case, and activity access handlers before checking again. Custom PHP access
rules still require equivalent SQL rules, as described in the parent README.

A case referenced by any current or historical activity cannot be deleted,
including through storage APIs. Uninstalling this submodule is blocked while
such references exist, to avoid exposing activities when case restrictions are
removed. There is no cascading deletion. Unlinking a current activity does not
remove references in older revisions. A trusted, deliberate maintenance process
must handle retained records before uninstalling the integration.

## HTTP API

The [core HTTP integrations](../../README.md#http-api) require case view access
for case-linked activities, including JSON:API `include=case` and the case
relationship and related resource routes. JSON:API and REST validate the case
link before saving changes. With the default JSON:API filter access rules,
`filter[case.id]` returns an empty collection for users without **Administer
CRM**. Collections of case-linked activities use CRM Activity's `max-age: 0`
policy.

The `case_transition` bundle is read-only in forms and over HTTP, including for
CRM administrators. Save a case workflow transition to create a record.

## Transition recording

Call the existing workflow API on a saved case and save **the same object** in
the same request. Check the caller's case access and validate any changed contact
fields before invoking trusted PHP APIs:

```php
if (!$case->access('update', $account)) {
  throw new \RuntimeException('Case editing is not allowed.');
}
$violations = $case->validate();
if ($violations->count()) {
  throw new \InvalidArgumentException((string) $violations);
}
$workflow_manager->applyTransition($case, 'open', $account, 'Client contacted.');
$case->save();
```

Use injected `crm_case.workflow_manager` in services. It still validates the
transition and the acting user's transition permission. Calling a transition
without saving creates no CRM Activity. Direct assignment of `workflow_state`
without the manager does not create a transition activity.

The integration extends the manager's log creation point to capture the exact
log ID and UUID. It keeps pending records on the case object using a WeakMap;
it does not find the latest log or publish from the pre-save transition event.
The case update hook writes activities and a unique log-to-activity ledger in
the same database transaction as the case. Failures in activity storage or later
hooks roll back the case, activity, and ledger together. This is an atomic local
database operation, not a notification or external publication mechanism.

Repeated saves deduplicate by the original log ID. Multiple transitions before
one save produce one activity per log. The original revision and complete state
chain must match, so stale state changes fail instead of inventing history.
A failed save can be retried on the same object if its original log still exists.
If an outer transaction also rolled back the log, reload the case and reapply the
transition. Do the same after process failure or a new request. There is no
background replay or historical backfill of unconfirmed upstream logs.

Generated records use the `case_transition` type and `case_recorded` completed
status. Both must exist. The subject includes the source and destination state
IDs; the activity date is the log timestamp in UTC. Targets contain the saved
case client, the author is the log's actor, and source/assignees are empty.
Messages use the `plain_text` text format. The `generated` flag is true.

Trusted storage code can maintain these records directly. As with Drupal
entities generally, `save()` does not itself invoke access checks or validation.
CRM Case can retain the internal log when a transition is abandoned before
saving the case.

The service provider extends the concrete CRM Case workflow manager. Sites that
replace that service or the case form/access handlers must reconcile their
customizations before enabling this integration.

## Tests

Run the entire project's tests to include both standalone Activity and Case:

```sh
vendor/bin/phpunit -c web/core web/modules/custom/crm_activity
```

The integration tests cover real SQL filtering, aliases, Views relationships,
HTTP forms and APIs, Navigation, cross-user caches, grant revocation without
cache-tag invalidation, existing activities, uninstall protection, failed saves,
outer rollbacks, retries, state conflicts, and exact log identities.

Plans, scheduling, sequences, notifications, and migration are separate future
work. No CRM or CRM Case source patch is required.
