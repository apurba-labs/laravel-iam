<?php

namespace ApurbaLabs\IAM\Services\RBAC;

class PermissionResolver
{
    public function userPermissions($user, $scopeId = null): array
    {
        if (!AssignmentScope::valid($scopeId)) {
            return [];
        }

        // Pivot sync and permission edits do not reliably invalidate user cache entries.
        return $user->permissions($scopeId)->pluck('slug')->all();
    }

    public function can($user, string $permission, $scopeId = null): bool
    {
        if (!AssignmentScope::valid($scopeId)) {
            return false;
        }

        if (method_exists($user, 'roles')) {
            $roles = $user->roles()->where('iam_roles.has_full_access', true);
            AssignmentScope::constrain($roles, $scopeId);
            if ($roles->exists()) {
                return true;
            }
        }

        return array_intersect(
            $this->matchingSlugs($permission),
            $this->userPermissions($user, $scopeId)
        ) !== [];
    }

    public function usersWithPermission(string $permission, $scopeId = null)
    {
        $userModel = config('auth.providers.users.model');
        $slugs = $this->matchingSlugs($permission);

        return $userModel::query()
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
    }

    private function matchingSlugs(string $permission): array
    {
        $slugs = [$permission, '*.*'];
        if (str_contains($permission, '.')) {
            [$resource, $action] = explode('.', $permission);
            $slugs[] = "{$resource}.*";
            $slugs[] = "{$resource}.manage";
            $slugs[] = "*.{$action}";
        }

        return $slugs;
    }
}
