<?php

namespace ApurbaLabs\IAM\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Models\Permission;
use Illuminate\Support\Str;

class RoleController extends Controller
{
    /**
     * List all roles.
     */
    public function index()
    {
        return response()->json(
            Role::withCount([
                'permissions',
                'users'
            ])
            ->orderBy('name')
            ->get()
        );
    }

    /**
     * Show a single role.
     */
    public function show(Role $role)
    {
        return response()->json($role);
    }

    /**
     * Create a new role.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:iam_roles,name'],
            'description' => ['nullable', 'string'],
        ]);

        $role = Role::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);

        return response()->json($role, 201);
    }

    /**
     * Update an existing role.
     */
    public function update(Request $request, Role $role)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:iam_roles,name,' . $role->id],
            'description' => ['nullable', 'string'],
        ]);

        $role->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);

        return response()->json(
            $role->refresh()
        );
    }

    /**
     * Delete a role.
     */
    public function destroy(Role $role)
    {
        $role->delete();

        return response()->json([
            'message' => 'Role deleted successfully.',
        ]);
    }

    /**
     * Get permissions assigned to a role.
     */
    public function permissions(Role $role)
    {
        return response()->json(
            $role->permissions()->orderBy('name')->get()
        );
    }

    /**
     * Sync permissions for a role.
     */
    public function syncPermissions(Request $request, Role $role)
    {
        $data = $request->validate([
            'permissions' => ['array'],
            'permissions.*' => ['exists:iam_permissions,id'],
        ]);

        $role->permissions()->sync(
            $data['permissions'] ?? []
        );

        return response()->json([
            'message' => 'Permissions synchronized successfully.',
            'permissions' => $role->permissions()->get(),
        ]);
    }
}