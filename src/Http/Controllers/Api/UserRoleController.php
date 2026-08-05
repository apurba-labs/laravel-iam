<?php

namespace ApurbaLabs\IAM\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

use ApurbaLabs\IAM\Models\Role;

class UserRoleController extends Controller
{
    protected string $userModel;

    public function __construct()
    {
        $this->userModel = config('auth.providers.users.model');
    }

    /**
     * Get roles assigned to a user.
     */
    public function index($user)
    {
        $user = ($this->userModel)::findOrFail($user);

        return response()->json(
            $user->roles()->get()
        );
    }

    /**
     * Sync user roles.
     */
    public function sync($user, Request $request)
    {
        $request->validate([
            'roles' => ['required', 'array'],
            'roles.*' => ['exists:iam_roles,id'],
            'scope_id' => ['nullable', 'integer'],
        ]);

        $user = ($this->userModel)::findOrFail($user);

        $user->syncRoles(
            $request->roles,
            $request->scope_id
        );

        return response()->json([
            'message' => 'Roles updated successfully.',
        ]);
    }
    
    /**
     * Remove one role.
     */
    public function detach($user, Role $role)
    {
        $user = ($this->userModel)::findOrFail($user);

        $user->roles()->detach($role->id);

        return response()->json([
            'message' => 'Role removed successfully.',
        ]);
    }
}