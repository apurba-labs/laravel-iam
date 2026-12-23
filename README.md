# Laravel IAM (Identity & Access Management)

[![Latest Version on Packagist](https://img.shields.io/packagist/v/apurba-labs/laravel-iam.svg?style=flat-square)](https://packagist.org/packages/apurba-labs/laravel-iam)
[![Total Downloads](https://img.shields.io/packagist/dt/apurba-labs/laravel-iam.svg?style=flat-square)](https://packagist.org/packages/apurba-labs/laravel-iam)
[![License](https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square)](LICENSE.md)

A powerful, context-aware Identity and Access Management (IAM) system for Laravel. Inspired by AWS IAM, built for modern SaaS architectures.

## Security and upgrade guide

**Breaking change.** All package routes under /api/iam, including check and user role listings, are disabled by default. Applications using only IAM in PHP, Blade, middleware or Gate need no Sanctum installation. Clear old route and configuration caches **before serving upgraded code**. Old cached routes may still lack authorization middleware.

To enable management, configure Laravel Sanctum and the api middleware group, run `php artisan vendor:publish --tag=iam-config` and set management_enabled to boolean true in config/iam.php. Define a host Gate in a service provider's boot method. For example, with a host-controlled boolean administrator flag on the user model,

~~~php
\Illuminate\Support\Facades\Gate::define('iam.manage',
    fn (\App\Models\User $user): bool => $user->is_iam_administrator === true
);
~~~

Keep that flag outside user-editable data. Reserve iam.manage for this Gate. The IAM Gate bridge skips it, including for wildcard and full-access roles. Audit host Gate::before callbacks because they can override a defined Gate. Rebuild configuration and route caches in that order after changes. Resource route names now start with iam.

Treat management operators as fully trusted. They can create full-access and system roles, promote regular roles, sync visible roles (including system roles), change scopes and grant wildcard permissions. System roles cannot be edited, deleted or remapped by HTTP. Permissions backing hidden or system roles cannot be edited or deleted by HTTP. Use trusted application code for protected changes. POST /api/iam/check evaluates the caller globally and rejects scope input.

### Laravel Gate and policy precedence

**Compatibility change for overlapping names.** A registered Laravel ability now owns its decision, including a denial. For example, if the host defines a Gate for billing.export, Laravel checks that Gate even when IAM grants billing.* or full access. Review duplicate names before upgrading. An explicit IAM::can call still evaluates IAM grants alone. The management endpoint always requires the host's iam.manage Gate.

For unregistered abilities, the IAM Gate bridge accepts no arguments or one positional scope ID (including null). Model instances, class names and other policy arguments pass through to Laravel. An IAM denial leaves native authorization available. A positive IAM decision short-circuits subsequent callbacks.

Laravel cannot infer whether an unregistered name is intended for IAM. Full access and wildcards can therefore allow unrelated unregistered checks, including a bare ability without a model. Register host-only checks explicitly with Gate::define or supply the model or class to its policy. Avoid relying on a bare ability being undefined as a denial. Review other host Gate callbacks independently.

Authenticated users outside the IAM Authorizable contract receive HTTP 403 from IAM permission middleware and fail both IAM Blade conditions. Native Laravel authorization remains available.

### Scope rules

Only null denotes global access. Use positive PHP integers or canonical decimal strings within PHP integer range. Invalid IDs deny checks. Assignment helpers reject them. Global grants apply globally and in every valid scope. Scoped grants apply only in their own scope. This includes wildcard, manage and full-access grants and workflow queries. No matching assignment means no IAM grant. Host policies can independently authorize through Gate. rolesForUser and permissionsForUser are cross-scope inventories, unsuitable for access checks.

**Middleware change.** Routes default to global checks. For scoped operations run host middleware first, resolve the actual resource and bind its verified scope before IAM runs.

~~~php
$request->attributes->set('iam_scope_id', $invoice->scope_id);
~~~

Reject missing or unknown resource scopes in that middleware and restrict data queries to the same scope. Never copy an unverified client value into the attribute. X-Scope-ID is optional and must match the bound scope. Header-only scoping now returns 403. The package validates ID format without requiring an iam_scopes row for programmatic checks.

Permission reads now query the database directly to avoid stale grants after mapping changes. Account for additional reads when sizing workloads.

## Quick Example

```php
IAM::can($user, 'inventory.approve', $branchId);
IAM::can($user, 'post.edit')
IAM::usersWithPermission('approval.finance.approve')
IAM::usersWithRole('manager')
IAM::rolesForUser($user)
IAM::permissionsForUser($user)
```

```md
Example:
IAM::rolesForUser(auth()->user())

Use cases:
profile screens 
admin UI 
audit ordebug
```
```md
Example:
IAM::permissionsForUser(auth()->user())

Use cases:
effective permission display
debug tools
admin dashboards
policy introspection
```
---

## Installation

Install the package via composer:

```bash
composer require apurba-labs/laravel-iam
```
Run migrations:
```php
php artisan migrate
```
---
## Key Features

* **Contextual Scopes:** Assign roles to users for specific branches or tenants.
* **Wildcard Logic:** Support for `resource.*`, `*.action`, and `*.*` overrides.
* **Action Aliasing:** Built-in `manage` capability (grants all actions for a resource).
* **Developer Friendly:** Dynamic Resource & Action registration.
* **Performance First:** Built-in caching for permission resolution.

---
## ⚖️ Design Philosophy: Contextual Authority

Most RBAC (Role-Based Access Control) packages treat permissions as "Global Flags." In modern SaaS and Enterprise applications, authority is rarely that simple. 

**Laravel IAM** is built on the principle that power is **Contextual**. A user might be a `Manager` in the *Dhaka Branch* but only a `Viewer` in the *Chittagong Branch*. Our engine resolves this complexity using a prioritized hierarchy we call the **Four Levels of Truth**.

### 🧠 The "Four Levels of Truth"

When you check a permission like `invoice.approve`, the engine doesn't just look for a string match. It evaluates authority from the broadest scope to the most specific to ensure maximum flexibility and security.

#### 🔑 Permission Hierarchy: "Context-Aware RBAC"

| Level | Type | Example | Description |
| :---: | :--- | :--- | :--- |
| **1** | `Global` | `*.*` | **Full Access**: Absolute power across all resources and actions. |
| **2** | `Resource` | `invoice.*` | **Module Control**: Full authority over a specific resource. |
| **3** | `Action` | `*.approve` | **Action Specialist**: Specific action allowed system-wide. |
| **4** | `Atomic` | `invoice.approve` | **Task Specific**: One specific action on one resource. |

> **Performance Note:** The engine uses a "Fast-Pass" strategy. If Level 1 or 2 is satisfied, the resolution exits immediately, ensuring that administrative accounts experience zero latency during authorization checks.

---
## 🧱 Architectural Design Patterns

Laravel IAM is not just a collection of scripts; it is a structured engine built using industry-standard patterns to ensure scalability and maintainability.

### 🗄️ Registry Pattern
We use a **Registry Pattern** for Resource and Action management. This decouples your application's domain logic from the database, allowing you to register permissions dynamically via Service Providers without hitting the database on every boot.

### 🛡️ Singleton & Manager Pattern
The `IAMManager` acts as a **Singleton** within the Laravel Service Container. This ensures a single source of truth for authorization checks during a request lifecycle, enabling efficient memory usage and consistent caching.

### 🔌 Facade & Proxy Pattern
By providing a **Facade**, we offer a clean, expressive API (`IAM::can()`). Internally, this proxies calls to the underlying `PermissionResolver`, shielding the developer from the complexity of the hierarchical resolution logic.

### 🔍 Strategy Pattern
The `PermissionResolver` employs a **Strategy Pattern** to evaluate permissions. It switches between "Global," "Wildcard," and "Atomic" strategies to find the fastest path to an authorization decision.

---
## 🛠 Usage

### 1. Setup your Model
```markdown
Implement the Authorizable contract and add the HasRoles trait to your User model. This unlocks the relationship and authority checks.
```
```php
use ApurbaLabs\IAM\Traits\HasRoles;
use ApurbaLabs\IAM\Contracts\Authorizable;

class User extends Authenticatable implements Authorizable {
    use HasRoles;
}
```
### 2. Registering Resources & Actions
```markdown
Define your application's domain in AppServiceProvider.php. This populates the internal registry used for the "Four Levels of Truth" engine.
Register your modules in `AppServiceProvider.php`:
```
```php
use ApurbaLabs\IAM\Facades\IAM;

public function boot(): void
{
    IAM::registerResources([
        'expense' => 'Expense Approval',
        'requisition' => 'Requisition',
    ]);

    IAM::registerActions([
        'view',
        'create',
        'approve',
        'reject',
    ]);
}
```
---
### Default Actions

The IAM system includes a set of built-in default actions.  
If you do not explicitly register actions, these defaults will be used automatically.

#### Default Actions

- `create`
- `read`
- `update`
- `delete`
- `list`

#### Workflow Actions

- `publish`
- `approve`
- `reject`
- `refund`

#### Special Actions

- `manage` → Grants all actions for a resource
- `*` (wildcard) → Full system-level access

#### Custom Actions
If needed, you can override defaults:
```php
IAM::registerActions([
    'submit',
    'approve',
    'archive',
]);
```
💡 Tip: Default actions are recommended for most use cases and ensure consistency across modules.
---
### 3. Sync Permissions
Run:
```bash
php artisan iam:sync-permissions
```
This will generate permissions like:

- expense.view
- expense.approve
- requisition.create

💡 This approach allows fully dynamic and scalable permission management.

### 4. Authorization Logic
```md
#### Via Facade
The Facade is the most flexible way to check authority, especially for multi-tenant or scoped applications.
```
```php
// Global Check (Does this user have global inventory access?)
IAM::can($user, 'inventory.view');

// Contextual Check (Is this user a Manager specifically for Branch 101?)
IAM::can($user, 'inventory.approve', 101);

```
```md
#### Via Middleware

Perfect for protecting API routes. Bind the verified resource scope before IAM middleware as described above.
```
```php
// Single permission check
Route::middleware('iam:inventory.view')->get('/inventory', ...);

// Multiple permissions (OR logic)
Route::middleware('iam:payroll.edit|payroll.manage')->post('/payroll', ...);

```
### 5. UI Integration (Blade Magic)
```md
We’ve provided expressive Blade directives to keep your templates clean. No more messy @if blocks.
#### Permission Checks
{{-- Checks if the user can approve in the current branch context --}}
@iam('invoice.approve', 101)
    <button class="btn-success">Approve Invoice</button>
@else
    <span class="text-muted">Read-only Access</span>
@endiam
```
#### Role Checks
```md
@{{-- Check for a role in a specific scope --}}
@role('manager', 101)
    <div class="badge">Branch Manager</div>
@endrole
```
#### Global UI logic
```md
{{-- If you omit the second argument, the system checks for Global authority (where scope_id is null):}}
@role('admin')
    <nav>System Settings</nav>
@endrole

```
```md
### 6. Workflow Resolution
Need to find who to notify? Use the resolver to find users with specific authority within a specific scope.
```PHP
// Returns a collection of Users who can approve invoices for Branch 101
$approvers = IAM::usersWithPermission('invoice.approve', 101);
```
---
## Roadmap

We are committed to making **Laravel IAM** the standard for contextual authorization. Here is what's coming next:

### v0.3.0 - The "Developer Experience" Update
- [ ] **Custom Middleware Aliases:** Support for `@iam:invoice.view,scope_id` directly in routes.
- [ ] **Policy Integration:** Seamless bridge between `IAM::can` and Laravel's native `Gate` and `Policy` system.
- [ ] **Audit Logs:** A built-in observer to log every permission change for compliance.

### v0.4.0 - The "Admin UI" Update
- [ ] **Blade Component Library:** Pre-built Tailwind components for Role/Permission management.
- [ ] **Visual Permission Matrix:** A console command to generate a table of who-can-do-what across scopes.

### v1.0.0 - Stability & Performance
- [ ] **Caching Layer:** Redis integration for high-performance permission resolution.
- [ ] **API Documentation:** Comprehensive documentation site with real-world use cases.
- [ ] **Stable Release:** Long-term support (LTS) version.

---
```md
## 🌟 Support the Project

If this package saved you time or simplified your authorization logic:

👉 Give it a **⭐ Star on GitHub**

Your support helps grow the project and bring more advanced features to the community 🚀
---
📄 License
The MIT License (MIT). Please see License File for more information.