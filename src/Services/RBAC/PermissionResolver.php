<?php

namespace ApurbaLabs\IAM\Services\RBAC;

class PermissionResolver
{
    public function userPermissions($user, $scopeId = null): array
    {
        if (!AssignmentScope::valid($scopeId)) {
            return [];
        }

        return $user->permissions($scopeId)->pluck('slug')->all();
    }

    public function can($user, string $permission, $scopeId = null): bool
    {
        if (!AssignmentScope::valid($scopeId)) {
            return false;
        }

        $slugs = PermissionSlug::matchingGrants($permission);

        if ($slugs === []) {
            return false;
        }

        if (method_exists($user, 'roles')) {
            $roles = $user->roles()
                ->where('iam_roles.has_full_access', true);

            AssignmentScope::constrain($roles, $scopeId);

            if ($roles->exists()) {
                return true;
            }
        }

        return array_intersect(
            $slugs,
            $this->userPermissions($user, $scopeId)
        ) !== [];
    }

    public function usersWithPermission(string $permission, $scopeId = null)
    {
        $userModel = config('auth.providers.users.model');
        $slugs = PermissionSlug::matchingGrants($permission);

        if ($slugs === [] || !AssignmentScope::valid($scopeId)) {
            return (new $userModel())->newCollection();
        }

        $candidates = $userModel::query()
            ->whereHas('roles', function ($roles) use ($slugs, $scopeId) {
                AssignmentScope::constrain($roles, $scopeId);

                $roles->where(function ($query) use ($slugs) {
                    $query->where('iam_roles.has_full_access', true)
                        ->orWhereHas('permissions', function ($permissions) use ($slugs) {
                            $permissions->whereIn('iam_permissions.slug', $slugs);
                        });
                });
            })
            ->get();

        // SQL collations may match differently across database engines.
        // Confirm every candidate using the same authorization rules.
        return $candidates->filter(
            fn ($user) => $this->can($user, $permission, $scopeId)
        )->values();
    }
}
