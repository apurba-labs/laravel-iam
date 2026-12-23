<?php

namespace ApurbaLabs\IAM\Http\Controllers\Api;

use ApurbaLabs\IAM\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    /**
     * List all visible roles.
     */
    public function index()
    {
        $roles = Role::query()
            ->where('is_hidden', false)
            ->withCount([
                'permissions',
                'users',
            ])
            ->orderBy('name')
            ->get();

        return response()->json($roles);
    }

    /**
     * Show a visible role.
     */
    public function show(Role $role)
    {
        $role = $this->ensureVisible($role);

        return response()->json(
            $role->loadCount([
                'permissions',
                'users',
            ])
        );
    }

    /**
     * Create a visible role.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                'unique:iam_roles,name',
            ],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                'unique:iam_roles,slug',
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'is_system' => [
                'sometimes',
                'boolean',
            ],
            'has_full_access' => [
                'sometimes',
                'boolean',
            ],
        ]);

        $slug = $data['slug'] ?? Str::slug($data['name']);

        if (
            Role::query()
                ->where('slug', $slug)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'slug' => 'The generated role slug is already in use.',
            ]);
        }

        $role = Role::query()->create([
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'is_system' => $data['is_system'] ?? false,
            'is_hidden' => false,
            'has_full_access' => $data['has_full_access'] ?? false,
        ]);

        return response()->json(
            $role->loadCount([
                'permissions',
                'users',
            ]),
            201
        );
    }

    /**
     * Update a visible role.
     */
    public function update(
        Request $request,
        Role $role
    ) {
        $role = $this->ensureVisible($role);
        abort_if($role->is_system, 403);

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('iam_roles', 'name')
                    ->ignore($role->id),
            ],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('iam_roles', 'slug')
                    ->ignore($role->id),
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'is_system' => [
                'sometimes',
                'boolean',
            ],
            'has_full_access' => [
                'sometimes',
                'boolean',
            ],
        ]);

        $role->update([
            'name' => $data['name'],
            'slug' => $data['slug'] ?? $role->slug,
            'description' => $data['description'] ?? null,
            'is_system' => $data['is_system']
                ?? $role->is_system,
            'has_full_access' => $data['has_full_access']
                ?? $role->has_full_access,
        ]);

        return response()->json(
            $role->refresh()->loadCount([
                'permissions',
                'users',
            ])
        );
    }

    /**
     * Delete a visible custom role.
     */
    public function destroy(Role $role)
    {
        $role = $this->ensureVisible($role);

        if ($role->is_system) {
            throw ValidationException::withMessages([
                'role' => 'System roles cannot be deleted.',
            ]);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => 'This role is currently assigned to one or more users.',
            ]);
        }

        $role->permissions()->detach();
        $role->delete();

        return response()->json([
            'message' => 'Role deleted successfully.',
        ]);
    }

    /**
     * Get permissions assigned to a visible role.
     */
    public function permissions(Role $role)
    {
        $role = $this->ensureVisible($role);

        $permissions = $role->permissions()
            ->orderBy('name')
            ->get();

        return response()->json($permissions);
    }

    /**
     * Synchronize permissions for a visible role.
     */
    public function syncPermissions(
        Request $request,
        Role $role
    ) {
        $role = $this->ensureVisible($role);
        abort_if($role->is_system, 403);

        if ($role->has_full_access) {
            throw ValidationException::withMessages([
                'role' => 'This role has full access. Disable full access before modifying individual permissions.',
            ]);
        }

        $data = $request->validate([
            'permissions' => [
                'sometimes',
                'array',
            ],
            'permissions.*' => [
                'integer',
                'exists:iam_permissions,id',
            ],
        ]);

        $role->permissions()->sync(
            $data['permissions'] ?? []
        );

        return response()->json([
            'message' => 'Permissions synchronized successfully.',
            'permissions' => $role->permissions()
                ->orderBy('name')
                ->get(),
        ]);
    }

    /**
     * Prevent hidden roles from being exposed through normal APIs.
     */
    private function ensureVisible(Role $role): Role
    {
        abort_if($role->is_hidden, 404);

        return $role;
    }
}