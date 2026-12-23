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
     * Assign a role to a user within a specific scope.
     */
    public function assignRole($roleIdentifier, $scopeId = null)
    {
        if (!AssignmentScope::valid($scopeId)) {
            throw new \InvalidArgumentException('Invalid IAM scope.');
        }

        $role = null;

        // If it's already a Role object, use it directly
        if ($roleIdentifier instanceof Role) {
            $role = $roleIdentifier;
        } 
        // If it's a numeric ID
        elseif (is_numeric($roleIdentifier)) {
            $role = Role::find($roleIdentifier);
        } 
        // If it's a String (Slug or Name)
        else {
            $role = Role::where('slug', $roleIdentifier)
                        ->orWhere('name', $roleIdentifier)
                        ->first();
        }

        if ($role) {
            // We use attach or syncWithoutDetaching with the pivot data
            $this->roles()->syncWithoutDetaching([
                $role->id => ['scope_id' => $scopeId]
            ]);
            
            $this->flushIAMCache();
            
            return $this;
        }

        throw new \Exception("Role [{$roleIdentifier}] not found.");
    }

    /**
     * Sync roles to the user with optional scope.
     */
    public function syncRoles(array $roles, $scopeId = null)
    {
        if (!AssignmentScope::valid($scopeId)) {
            throw new \InvalidArgumentException('Invalid IAM scope.');
        }

        $payload = [];

        foreach ($roles as $roleId) {
            $payload[$roleId] = [
                'scope_id' => $scopeId,
            ];
        }

        $this->roles()->sync($payload);

        $this->flushIAMCache();

        return $this;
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