<?php

namespace ApurbaLabs\IAM\Traits;

use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Services\RBAC\AssignmentScope;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Cache;

trait HasRoles
{
    /**
     * Relationship to Roles with Pivot Data (scope_id)
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'iam_user_role')
            ->withPivot('scope_id');
    }

    /**
     * Check if user has a specific role in a specific scope.
     */
    public function hasRole($role, $scopeId = null): bool
    {
        return $this->roles()
            ->where(function ($q) use ($role) {
                $q->where('name', $role)->orWhere('slug', $role);
            })
            ->where(fn ($query) => AssignmentScope::constrain($query, $scopeId))
            ->exists();
    }

    /**
     * Assign a role without changing assignments in other scopes.
     */
    public function assignRole($roleIdentifier, $scopeId = null)
    {
        $this->validateAssignmentScope($scopeId);
        $role = $this->resolveAssignmentRole($roleIdentifier);

        $this->getConnection()->transaction(function () use ($role, $scopeId) {
            $this->lockAssignmentOwner();

            $relation = $this->assignmentRelation($scopeId);

            if (!$relation->whereKey($role->getKey())->exists()) {
                $this->roles()->attach($role->getKey(), [
                    'scope_id' => $scopeId,
                ]);
            }
        });

        $this->unsetRelation('roles');
        $this->flushIAMCache();

        return $this;
    }

    /**
     * Remove a role from one exact scope.
     */
    public function removeRole($roleIdentifier, $scopeId = null)
    {
        $this->validateAssignmentScope($scopeId);
        $role = $this->resolveAssignmentRole($roleIdentifier);

        $this->getConnection()->transaction(function () use ($role, $scopeId) {
            $this->lockAssignmentOwner();

            $this->assignmentRelation($scopeId)
                ->detach($role->getKey());
        });

        $this->unsetRelation('roles');
        $this->flushIAMCache();

        return $this;
    }

    /**
     * Replace role assignments within one exact scope.
     */
    public function syncRoles(array $roles, $scopeId = null)
    {
        $this->validateAssignmentScope($scopeId);

        $this->getConnection()->transaction(function () use ($roles, $scopeId) {
            $this->lockAssignmentOwner();

            $roleIds = [];

            // Resolve every role before changing existing assignments.
            foreach ($roles as $identifier) {
                $role = $this->resolveAssignmentRole($identifier);
                $roleIds[] = $role->getKey();
            }

            $roleIds = array_values(array_unique($roleIds));

            $current = $this->assignmentRelation($scopeId)
                ->get()
                ->modelKeys();

            $remove = array_values(array_diff($current, $roleIds));
            $add = array_values(array_diff($roleIds, $current));

            if ($remove !== []) {
                $this->assignmentRelation($scopeId)->detach($remove);
            }

            foreach ($add as $roleId) {
                $this->roles()->attach($roleId, [
                    'scope_id' => $scopeId,
                ]);
            }
        });

        $this->unsetRelation('roles');
        $this->flushIAMCache();

        return $this;
    }

    /**
     * Mutations target an exact scope, never global fallback.
     */
    private function assignmentRelation($scopeId): BelongsToMany
    {
        $relation = $this->roles();

        return $scopeId === null
            ? $relation->wherePivotNull('scope_id')
            : $relation->wherePivot('scope_id', $scopeId);
    }

    private function validateAssignmentScope($scopeId): void
    {
        if (!AssignmentScope::valid($scopeId)) {
            throw new \InvalidArgumentException('Invalid IAM scope.');
        }

        if (!$this->exists || $this->getKey() === null) {
            throw new \InvalidArgumentException(
                'IAM assignments require a persisted user.'
            );
        }
    }

    /**
     * Serialize cooperating assignment mutations for this user.
     */
    private function lockAssignmentOwner(): void
    {
        $this->newQuery()
            ->whereKey($this->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function resolveAssignmentRole($identifier): Role
    {
        if ($identifier instanceof Role) {
            $role = $identifier->exists
                ? Role::find($identifier->getKey())
                : null;
        } elseif (
            (is_int($identifier) || is_string($identifier))
            && AssignmentScope::valid($identifier)
        ) {
            $role = Role::find($identifier);
        } elseif (
            is_string($identifier)
            && $identifier !== ''
            && !is_numeric($identifier)
        ) {
            $matches = Role::query()
                ->where(function ($query) use ($identifier) {
                    $query->where('slug', $identifier)
                        ->orWhere('name', $identifier);
                })
                ->limit(2)
                ->get();

            if ($matches->count() > 1) {
                throw new \InvalidArgumentException(
                    'Ambiguous IAM role identifier.'
                );
            }

            $role = $matches->first();
        } else {
            $role = null;
        }

        if (!$role) {
            throw new \InvalidArgumentException(
                'IAM role not found or invalid.'
            );
        }

        return $role;
    }

    /**
     * Get unique permissions for this user, filtered by scope.
     * This uses a single query instead of flattening in PHP.
     */
    public function permissions($scopeId = null)
    {
        return Permission::query()
            ->whereHas('roles.users', function ($q) use ($scopeId) {
                $q->whereKey($this->getKey());
                AssignmentScope::constrain($q, $scopeId);
            })
            ->get();
    }

    /**
     * Helper to clear the IAM cache for this specific user.
     */
    public function flushIAMCache(): void
    {
        $key = "iam:user:{$this->id}:cache_version";

        Cache::increment($key);
    }
}