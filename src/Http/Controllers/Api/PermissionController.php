<?php

namespace ApurbaLabs\IAM\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use ApurbaLabs\IAM\Models\Permission;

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
            'name' => ['required', 'string', 'unique:iam_permissions,name'],
            'resource' => ['required', 'string'],
            'action' => ['required', 'string'],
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
        $data = $request->validate([
            'name' => 'required|string|unique:iam_permissions,name,' . $permission->id,
            'resource' => 'required|string',
            'action' => 'required|string',
            'description' => 'nullable|string',
        ]);

        $permission->update($data);

        return response()->json(
            $permission->refresh()
        );
    }

    /**
     * Delete a permission.
     */
    public function destroy(Permission $permission)
    {
        $permission->delete();

        return response()->json([
            'message' => 'Permission deleted successfully.',
        ]);
    }
}