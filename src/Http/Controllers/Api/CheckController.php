<?php

namespace ApurbaLabs\IAM\Http\Controllers\Api;

use ApurbaLabs\IAM\Contracts\Authorizable;
use ApurbaLabs\IAM\Services\RBAC\PermissionSlug;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class CheckController extends Controller
{
    public function check(Request $request)
    {
        // This endpoint reports global authority only.
        abort_if($request->headers->has('X-Scope-ID') || $request->exists('scope_id'), 422);
        $request->validate([
            'permission' => [
                'bail',
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (PermissionSlug::matchingGrants($value) === []) {
                        $fail('A concrete permission slug is required.');
                    }
                },
            ],
        ]);

        $user = $request->user();

        // Ensure the user model follows your IAM rules
        if (!$user instanceof Authorizable) {
            return response()->json([
                'error' => 'User model does not implement IAM Authorizable interface.'
            ], 422);
        }

        return response()->json([
            'allowed' => app('iam')->can($user, $request->permission),
            'meta' => [
                'user_id' => $user->id,
                'permission' => $request->permission
            ]
        ]);
    }
}