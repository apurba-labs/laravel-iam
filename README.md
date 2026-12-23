# Laravel IAM

[![Latest Version on Packagist](https://img.shields.io/packagist/v/apurba-labs/laravel-iam.svg?style=flat-square)](https://packagist.org/packages/apurba-labs/laravel-iam)
[![Total Downloads](https://img.shields.io/packagist/dt/apurba-labs/laravel-iam.svg?style=flat-square)](https://packagist.org/packages/apurba-labs/laravel-iam)
[![License](https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square)](LICENSE)

Context-aware Identity and Access Management for Laravel
applications, providing role-based access control, scoped
assignments, canonical permissions and wildcard authorization.

## Features

- Global and scoped role assignments.
- Independent assignments across multiple scopes.
- Canonical resource-action permissions.
- Resource and action wildcard grants.
- Full-access roles.
- Dynamic resource and action registration.
- Transactional permission synchronization.
- Laravel middleware and Blade integration.
- Optional Laravel Gate integration.
- Optional protected management API.
- Database-level assignment and mapping uniqueness.

## Version 2.0

Version 2.0 introduces breaking security and authorization changes.

Existing installations must review the
[upgrade guide](UPGRADING.md) before upgrading.

Management routes and automatic Laravel Gate integration are
disabled by default.

## Requirements and verification

- PHP 8.4 within the supported Composer constraint.
- A Laravel application with a compatible users table.
- A compatible relational database.

| Component | Verification |
|---|---|
| PHP 8.4.21 | Passed |
| Laravel 11.51.0 | Package regression passed |
| SQLite | 153 tests, 687 assertions |
| MariaDB 10.11.20 | Migration and database integrity acceptance |

MariaDB acceptance includes installation, rollback, populated
migration round trips, duplicate detection, foreign key integrity
and independent-connection uniqueness checks.

Other framework and database combinations require separate
verification. Database-level concurrency acceptance does not
establish concurrency safety for every application service.

## Installation

~~~sh
composer require apurba-labs/laravel-iam:^2.0
~~~

Ensure the host application's users table exists before the IAM
user-role migration runs.

Review the migration plan before applying migrations:

~~~sh
php artisan migrate:status
php artisan migrate
~~~

Existing installations must follow the upgrade guide first.

## User model

Implement the Authorizable contract and use the HasRoles trait.

~~~php
use ApurbaLabs\IAM\Contracts\Authorizable;
use ApurbaLabs\IAM\Traits\HasRoles;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable implements Authorizable
{
    use HasRoles;
}
~~~

## Register resources and actions

Register application resources in a service provider.

~~~php
use ApurbaLabs\IAM\Facades\IAM;

public function boot(): void
{
    IAM::registerResources([
        'feedback.submission' => 'Customer Feedback',
        'feedback.report' => 'Feedback Reports',
    ]);

    IAM::registerActions([
        'view',
        'export',
    ]);
}
~~~

Custom actions extend the built-in action registry.

Built-in actions include create, read, update, delete, list,
publish, approve, reject, refund, manage and the wildcard action.

Preview and synchronize permissions:

~~~sh
php artisan iam:sync-permissions --dry-run
php artisan iam:sync-permissions
~~~

Synchronization creates missing permissions by canonical slug,
preserves existing records and does not remove obsolete grants.

## Roles and permissions

Create roles and permissions using trusted application code.

~~~php
use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Models\Role;

$role = Role::create([
    'name' => 'Report Viewer',
    'slug' => 'report-viewer',
]);

$permission = Permission::firstOrCreate([
    'slug' => 'feedback.report.export',
]);

$role->permissions()->syncWithoutDetaching([
    $permission->id,
]);
~~~

Assign the role globally or within a verified application scope.

~~~php
$user->assignRole($role);
$user->assignRole($role, 101);
$user->assignRole($role, 102);
~~~

Remove only the assignment in scope 101:

~~~php
$user->removeRole($role, 101);
~~~

Replace assignments within scope 102 only:

~~~php
$user->syncRoles([$role->id], 102);
~~~

Omitting the scope targets global assignments only.

Global grants apply globally and within every valid scope.
Scoped grants apply only within their exact scope.

The host application must authorize role mutations and validate
scope existence and ownership.

See the [scoped assignment contract](docs/scoped-role-assignment.md).

## Permission checks

~~~php
use ApurbaLabs\IAM\Facades\IAM;

IAM::can($user, 'feedback.report.export');
IAM::can($user, 'feedback.report.export', 101);
~~~

A concrete request for feedback.report.export may be authorized by:

| Grant | Meaning |
|---|---|
| feedback.report.export | Exact permission |
| feedback.report.* | All actions on this resource |
| feedback.report.manage | All actions on this resource |
| *.export | Export across resources |
| *.* | All valid concrete permissions |
| Full-access role | All valid concrete permissions |

The final dot separates the resource from the action.

Parent resource grants do not automatically authorize nested
resources. For example, feedback.* does not grant
feedback.report.export.

Bare abilities, malformed slugs and wildcard authorization
requests are denied by IAM.

See the [permission contract](docs/permission-contract.md).

## Middleware

Use authentication middleware before IAM permission middleware.

~~~php
Route::middleware([
    'auth',
    'iam:feedback.report.export',
])->get('/reports', [ReportController::class, 'index']);
~~~

Multiple permissions may be combined using OR logic.

~~~php
'iam:feedback.report.view|feedback.report.export'
~~~

For scoped routes, trusted host middleware must first resolve
the actual resource and bind its verified scope:

~~~php
$request->attributes->set(
    'iam_scope_id',
    $resource->scope_id
);
~~~

Never copy an unverified client scope directly into this attribute.

The optional X-Scope-ID header must match the verified scope.
Header-only scope selection is not supported.

The application remains responsible for restricting resource
queries to the authorized scope.

## Blade integration

~~~blade
@iam('feedback.report.export', 101)
    <button>Export report</button>
@endiam

@role('report-viewer', 101)
    <span>Report Viewer</span>
@endrole
~~~

Blade directives control presentation only. Always enforce
authorization on the server.

## Laravel Gate integration

Automatic Gate integration is disabled by default.

Publish the package configuration if customization is required:

~~~sh
php artisan vendor:publish --tag=iam-config
~~~

Set gate_integration_enabled to boolean true to opt in.

Explicitly registered host Gates retain their decisions relative
to the IAM bridge, including denials.

IAM may grant unregistered canonical abilities with zero
arguments or one valid scope argument.

Model and class policy arguments are left to Laravel.

An IAM grant can short-circuit later authorization callbacks.
Review host Gate callbacks and overlapping ability names
before enabling the integration.

## Management API

Package management routes are disabled by default.

Enable them only after:

1. Configuring Laravel Sanctum and the api middleware group.
2. Defining the host application's iam.manage Gate.
3. Reviewing administrator privileges.
4. Setting management_enabled to boolean true.

Example host-controlled management authorization:

~~~php
use Illuminate\Support\Facades\Gate;

Gate::define(
    'iam.manage',
    fn (\App\Models\User $user): bool =>
        $user->is_iam_administrator === true
);
~~~

The administrator flag is an example host application field.
It must be controlled by trusted application code and must
not be user-editable.

Treat management operators as fully trusted administrators.
Review other Gate::before callbacks that could override this Gate.

Do not expose internal package controllers through custom routes
without equivalent authentication and authorization controls.

See the [upgrade guide](UPGRADING.md) for cache and deployment
requirements.

## Workflow and administrative queries

~~~php
$approvers = IAM::usersWithPermission(
    'invoice.approve',
    101
);

$managers = IAM::usersWithRole('manager', 101);

$roles = IAM::rolesForUser($user);

$permissions = IAM::permissionsForUser($user);
~~~

The last two methods return cross-scope inventories for
administrative display. They are not authorization checks.

Permission resolution currently reads from the database to avoid
stale cached grants. Workflow resolution may perform additional
queries per candidate user.

## Security boundaries

IAM provides authorization primitives. The host application
remains responsible for:

- Authentication and account lifecycle.
- Tenant and resource ownership validation.
- Scope isolation in database queries.
- Authorization of administrative mutations.
- Protection of sensitive application data.
- Reviewing wildcard and full-access grants.
- Safe migration and deployment procedures.

Direct SQL and bulk query updates can bypass model validation.
Direct pivot mutations can bypass assignment service safeguards.

## Documentation

- [Upgrade guide](UPGRADING.md)
- [Changelog](CHANGELOG.md)
- [Permission contract](docs/permission-contract.md)
- [Scoped assignment contract](docs/scoped-role-assignment.md)
- [Development roadmap](docs/roadmap.md)

## License

Laravel IAM is open-source software licensed under the
[MIT License](LICENSE).
