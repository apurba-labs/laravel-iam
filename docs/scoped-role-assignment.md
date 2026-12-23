# Scoped Role Assignment Contract

## Assignment identity

Each assignment is identified by:

    user_id + role_id + scope_id

A null scope represents a global assignment.

The same user may hold the same role globally and within
multiple independent scopes.

## Assignment operations

### Assign

    $user->assignRole($role);
    $user->assignRole($role, 101);
    $user->assignRole($role, 102);

Assignment is additive and idempotent.

Existing assignments in other scopes are preserved.

### Remove

    $user->removeRole($role, 101);

Only the assignment in scope 101 is removed.

    $user->removeRole($role);

Only the global assignment is removed.

### Synchronize

    $user->syncRoles([$manager->id, $viewer->id], 101);

Replaces assignments within scope 101 only.

    $user->syncRoles([], 101);

Clears assignments within scope 101 only.

    $user->syncRoles([]);

Clears global assignments only.

All mutation methods return the user model.

## Authorization semantics

Global assignments apply to all valid requested scopes.

Scoped assignments apply only to their exact scope.

Global authorization checks exclude scoped assignments.

Removing a scoped assignment does not deny permissions
still granted by an applicable global assignment.

## Validation

Invalid scopes and unresolved role identifiers are rejected.

Ambiguous role names and slugs are rejected.

Assignments require a persisted user.

Synchronization resolves all requested roles before
modifying existing assignments.

## Transaction integrity

Assignment mutations use the user model connection.

User-row locking serializes cooperating mutations on
database engines supporting row-level locks.

Failed synchronization restores previous assignments.

Loaded role relationships are invalidated after successful
mutation.

## Upgrade considerations

The synchronization contract introduces a breaking change.

Previous versions could replace assignments across scopes
or move an existing role assignment into another scope.

Synchronization now modifies only the exact requested scope.

To move a global assignment into a specific scope,
explicitly assign the scoped role and remove the global
assignment. Use an enclosing transaction when the complete
transition must be atomic.

Applications should review all existing assignRole and
syncRoles calls before upgrading.

## Integration responsibilities

The host application must authorize assignment mutations
and validate the existence and ownership of scope IDs.

Scope IDs must belong to a consistent application-defined
scope namespace.

Direct pivot mutations bypass package-level safeguards.

The user, role and assignment tables must share the same
database connection.

Database-level uniqueness and engine-specific concurrency
acceptance are separate requirements.
