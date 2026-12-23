<?php

namespace ApurbaLabs\IAM\Http\Controllers\Api;

use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Services\RBAC\PermissionSlug;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PermissionController extends Controller
{
    /**
     * List all permissions.
     */
    public function index()
    {
        return response()->json(
            Permission::orderBy('resource')
                ->orderBy('action')
                ->get()
        );
    }

    /**
     * Show a single permission.
     */
    public function show(Permission $permission)
    {
        return response()->json($permission);
    }

    /**
     * Create a new permission.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'slug' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (!PermissionSlug::valid($value)) {
                        $fail('The permission slug is invalid.');
                    }
                },
                'unique:iam_permissions,slug',
            ],
            'name' => [
                'nullable',
                'string',
                'unique:iam_permissions,name',
            ],
            'resource' => ['nullable', 'string'],
            'action' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
        ]);

        return response()->json(
            Permission::create($data),
            201
        );
    }

    /**
     * Update an existing permission.
     */
    public function update(Request $request, Permission $permission)
    {
        $this->ensureMutable($permission);

        $data = $request->validate([
            'slug' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (!PermissionSlug::valid($value)) {
                        $fail('The permission slug is invalid.');
                    }
                },
                'unique:iam_permissions,slug,' . $permission->id,
            ],
            'name' => [
                'nullable',
                'string',
                'unique:iam_permissions,name,' . $permission->id,
            ],
            'resource' => ['nullable', 'string'],
            'action' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
        ]);

        $permission->update($data);

        return response()->json($permission->fresh());
    }

    /**
     * Delete a permission.
     */
    public function destroy(Permission $permission)
    {
        $this->ensureMutable($permission);

        $permission->delete();

        return response()->json([
            'message' => 'Permission deleted successfully.',
        ]);
    }

    private function ensureMutable(Permission $permission): void
    {
        abort_if($permission->roles()->where(function ($query) {
            $query->where('is_system', true)->orWhere('is_hidden', true);
        })->exists(), 403);
    }
}