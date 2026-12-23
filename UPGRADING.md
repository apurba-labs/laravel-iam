# Upgrading Laravel IAM to Version 2.0

Version 2.0 introduces breaking authorization, security and
database integrity changes.

Do not upgrade an existing production installation without
reviewing its permissions, role assignments and application
authorization behavior.

## 1. Prepare the upgrade

- Back up the application database and verify restoration.
- Preserve the existing application and Composer lock file.
- Test the upgrade against a representative database copy.
- Ensure PHP 8.4 and Laravel 12 compatibility before upgrading.
- Suspend application writes during production migrations.
- Review all custom IAM integrations and published migrations.

## 2. Migration ownership

The original user-role migration rollback no longer drops
the host application's users table.

Applications that copied or published the original migration
must inspect their local migration independently.

Updating the Composer package does not automatically correct
application-owned migration copies.

Never execute a destructive rollback to repair an existing
migration history.

## 3. Check existing database integrity

Version 2.0 introduces unique constraints for role-permission
mappings and global role assignments.

Run the following read-only queries against the target database
before applying the new migrations.

Adjust table names if the application uses database prefixes.

### Duplicate role-permission mappings

~~~sql
SELECT role_id, permission_id, COUNT(*) AS duplicate_count
FROM iam_role_permission
GROUP BY role_id, permission_id
HAVING COUNT(*) > 1;
~~~

### Duplicate global role assignments

~~~sql
SELECT user_id, role_id, COUNT(*) AS duplicate_count
FROM iam_user_role
WHERE scope_id IS NULL
GROUP BY user_id, role_id
HAVING COUNT(*) > 1;
~~~

### Duplicate scoped role assignments

~~~sql
SELECT user_id, role_id, scope_id, COUNT(*) AS duplicate_count
FROM iam_user_role
WHERE scope_id IS NOT NULL
GROUP BY user_id, role_id, scope_id
HAVING COUNT(*) > 1;
~~~

The expected result is zero rows from each query.

The new migrations reject duplicate role-permission mappings
and duplicate global assignments rather than deleting records.

Existing scoped uniqueness is retained.

Resolve inconsistent records through a separately reviewed
data correction procedure before migration.

MySQL and MariaDB schema operations may implicitly commit.
Do not assume that a failed migration automatically restores
every preceding schema operation.

## 4. Review permission slugs

Permissions now follow a canonical resource-action contract.

The final dot separates the resource from the action.

Examples:

- invoice.approve
- feedback.report.export
- approval.finance.approve

Review existing permission records:

~~~sql
SELECT id, slug, name, resource, action
FROM iam_permissions
ORDER BY id;
~~~

Review uppercase, malformed, bare and noncanonical slugs.

Existing records are not automatically normalized, merged,
deleted or rewritten.

Permission metadata is derived from the canonical slug when
saved through the Permission model.

Direct SQL and bulk updates bypass model validation.

### Wildcard behavior

For a request to feedback.report.export:

- feedback.report.* grants access.
- feedback.report.manage grants access.
- *.export grants access.
- *.* grants access.
- feedback.* does not grant access.

Parent resource grants do not automatically include nested
resources.

Action wildcard behavior may differ from previous versions
because nested resources now use final-dot parsing.

Review every wildcard and full-access role before upgrading.

Malformed slugs, bare abilities and wildcard authorization
requests are denied by IAM.

See docs/permission-contract.md for the complete contract.

## 5. Review role assignment behavior

Role assignments are identified by user, role and scope.

A null scope represents a global assignment.

Global and scoped assignments can coexist independently.

The following operations now affect only the requested scope:

~~~php
$user->assignRole($role, 101);
$user->removeRole($role, 101);
$user->syncRoles([$role->id], 101);
~~~

Omitting the scope targets global assignments only.

In particular:

~~~php
$user->syncRoles([]);
~~~

This clears global assignments without removing scoped roles.

Review existing code that previously depended on assignment
replacement across scopes.

Global grants continue to apply within every valid scope.

Scope IDs must be positive integers or canonical decimal
strings within the PHP integer range.

Only null represents global access.

The application remains responsible for scope existence,
ownership and authorization of assignment mutations.

See docs/scoped-role-assignment.md for further details.

## 6. Review Laravel Gate integration

Automatic IAM integration with Laravel Gate is disabled
by default.

Applications relying on automatic Gate authorization must
explicitly enable gate_integration_enabled.

When enabled:

- Explicitly registered Laravel Gates take precedence over IAM.
- IAM does not override their decisions.
- Model and class policy arguments remain with Laravel.
- IAM may grant unregistered canonical abilities.
- IAM denial leaves native authorization available.
- A positive IAM decision can short-circuit later callbacks.

The iam.manage ability is reserved for host management
authorization and is excluded from the IAM Gate bridge.

Review host Gate callbacks independently.

Explicit IAM::can checks remain available without enabling
automatic Gate integration.

## 7. Review scoped middleware

Header-only scope selection is no longer supported.

Trusted host middleware must resolve the actual resource
and bind its verified scope before IAM middleware executes.

~~~php
$request->attributes->set('iam_scope_id', $resource->scope_id);
~~~

The optional X-Scope-ID header must match the bound scope.

Never trust a client-provided scope without verifying resource
ownership and access.

The application must also restrict its database queries to
the authorized scope.

## 8. Review management API access

All package management routes are disabled by default.

This includes permission checks and user-role listings.

Enable management_enabled only after configuring Sanctum,
the api middleware group and a trusted host iam.manage Gate.

Package resource route names now use the iam. prefix.

The check endpoint evaluates global permissions and rejects
scope input.

Management operators must be treated as fully trusted
administrators because they can perform privileged role and
permission operations.

Do not expose internal controllers directly without equivalent
authentication and authorization controls.

System and hidden role protections do not replace host-level
administrative authorization.

## 9. Review permission synchronization

The synchronization command now uses canonical permission slugs
rather than display names.

~~~sh
php artisan iam:sync-permissions --dry-run
php artisan iam:sync-permissions
~~~

Synchronization validates registered combinations before writes,
preserves existing permission identities and mappings, and
creates missing permissions transactionally.

The dry-run option does not write permission records.

Synchronization does not automatically remove obsolete
permissions or correct inconsistent legacy records.

## 10. Review performance expectations

Permission resolution currently queries the database directly
to avoid stale authorization grants.

Workflow user resolution may execute additional queries per
candidate user.

Review application performance before deploying to workloads
with high authorization-check volume.

## 11. Apply the upgrade

After completing the preceding reviews in a representative
non-production environment:

1. Put the production application into maintenance mode.
2. Suspend relevant queue workers and other application writers.
3. Verify the database backup and restoration procedure.
4. Clear old route and configuration caches.
5. Install the approved package version.
6. Review and apply the migration plan.
7. Apply reviewed host configuration and authorization changes.
8. Rebuild configuration and route caches where applicable.
9. Run application authorization and database acceptance tests.
10. Resume application traffic and workers after acceptance.

Relevant commands include:

~~~sh
php artisan route:clear
php artisan config:clear

composer require apurba-labs/laravel-iam:^2.0

php artisan migrate:status
php artisan migrate

php artisan config:cache
php artisan route:cache
~~~

Adapt these commands to the application's deployment process.

Do not serve upgraded code with stale cached management routes.

## 12. Rollback planning

Prefer a reviewed application and database restoration plan
over blindly executing migration rollback commands.

The new uniqueness migrations have rollback implementations,
but removing constraints does not restore previous authorization
behavior or automatically reverse application data changes.

Restoring an older package version may also restore previously
identified security and migration ownership defects.

## 13. Verification coverage

Package acceptance completed with:

- PHP 8.4.21.
- Laravel 12.78.0.
- PHPUnit 11.5.58.
- SQLite: 153 tests and 689 assertions.
- MariaDB 10.11.20 migration and database integrity acceptance.
- Three independent-connection uniqueness scenarios.

MariaDB verification covers database constraints, migration
round trips, duplicate detection and foreign key integrity.

It does not establish complete service-level concurrency safety.

Other framework and database combinations require separate
acceptance before production use.

See docs/roadmap.md for outstanding compatibility and
engineering improvements.

## Framework support in v2.0.0

The v2.0.0 Composer contract targets PHP 8.4 and Laravel 12.

Laravel 10, 11 and 13 are outside the current release
dependency constraint. Laravel 13 compatibility verification
is deferred to the planned framework compatibility matrix.

Historical MariaDB 10.11.20 migration, integrity and
concurrency acceptance was performed before the Laravel 12
dependency refresh. Full application integration on Laravel 12
and MariaDB remains a separate acceptance milestone.
