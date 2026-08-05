<?php

namespace ApurbaLabs\IAM\Http\Controllers\Api;

use ApurbaLabs\IAM\Models\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

class UserRoleController extends Controller
{
    /**
     * Configured application user model.
     *
     * @var class-string<Model>
     */
    protected string $userModel;

    public function __construct()
    {
        $this->userModel = config(
            'auth.providers.users.model'
        );
    }

    /**
     * List the user's visible roles.
     */
    public function index($user)
    {
        $user = $this->findUser($user);

        $roles = $user->roles()
            ->where('iam_roles.is_hidden', false)
            ->orderBy('iam_roles.name')
            ->get();

        return response()->json($roles);
    }

    /**
     * Synchronize visible roles while preserving hidden roles.
     */
    public function sync(
        $user,
        Request $request
    ) {
        $data = $request->validate([
            'roles' => [
                'required',
                'array',
            ],
            'roles.*' => [
                'integer',
                'distinct',
                'exists:iam_roles,id',
            ],
            'scope_id' => [
                'nullable',
                'integer',
                'exists:iam_scopes,id',
            ],
        ]);

        $requestedRoleIds = collect($data['roles'])
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Reject hidden-role assignment
        |--------------------------------------------------------------------------
        |
        | Hidden roles may only be assigned through protected bootstrap or
        | recovery processes. They cannot be supplied through the normal API.
        |
        */

        $containsHiddenRole = Role::query()
            ->whereIn('id', $requestedRoleIds)
            ->where('is_hidden', true)
            ->exists();

        if ($containsHiddenRole) {
            throw ValidationException::withMessages([
                'roles' => 'Hidden roles cannot be assigned.',
            ]);
        }

        $user = $this->findUser($user);

        /*
        |--------------------------------------------------------------------------
        | Preserve existing hidden roles
        |--------------------------------------------------------------------------
        */

        $hiddenRoles = $user->roles()
            ->where('iam_roles.is_hidden', true)
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Resolve requested visible roles
        |--------------------------------------------------------------------------
        */

        $visibleRoleIds = Role::query()
            ->whereIn('id', $requestedRoleIds)
            ->where('is_hidden', false)
            ->pluck('id');

        $syncPayload = [];

        foreach ($hiddenRoles as $role) {
            $syncPayload[$role->id] = [
                'scope_id' => $role->pivot->scope_id,
            ];
        }

        foreach ($visibleRoleIds as $roleId) {
            $syncPayload[$roleId] = [
                'scope_id' => $data['scope_id'] ?? null,
            ];
        }

        $user->roles()->sync($syncPayload);

        $this->flushUserIamCache($user);

        return response()->json([
            'message' => 'Roles updated successfully.',
            'roles' => $user->roles()
                ->where('iam_roles.is_hidden', false)
                ->orderBy('iam_roles.name')
                ->get(),
        ]);
    }

    /**
     * Remove a visible role from a user.
     */
    public function detach(
        $user,
        Role $role
    ) {
        abort_if($role->is_hidden, 404);

        $user = $this->findUser($user);

        $user->roles()->detach($role->id);

        $this->flushUserIamCache($user);

        return response()->json([
            'message' => 'Role removed successfully.',
        ]);
    }

    /**
     * Find the configured application user.
     */
    private function findUser($id): Model
    {
        return ($this->userModel)::query()
            ->findOrFail($id);
    }

    /**
     * Clear cached IAM authority after role changes.
     */
    private function flushUserIamCache(Model $user): void
    {
        if (method_exists($user, 'flushIAMCache')) {
            $user->flushIAMCache();
        }
    }
}