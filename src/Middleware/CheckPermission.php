<?php

namespace ApurbaLabs\IAM\Middleware;

use ApurbaLabs\IAM\Contracts\Authorizable;
use ApurbaLabs\IAM\Services\RBAC\AssignmentScope;
use Closure;
use Illuminate\Http\Request;

class CheckPermission
{
    public function handle(Request $request, Closure $next, string $permissions)
    {
        $user = $request->user();

        if (!$user) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Unauthenticated'], 401)
                : abort(401);
        }

        abort_unless($user instanceof Authorizable, 403);

        // The host binds the resource scope. A header can only confirm it.
        $scopeId = $request->attributes->get('iam_scope_id');
        abort_unless(AssignmentScope::valid($scopeId), 403);

        if ($request->headers->has('X-Scope-ID')) {
            $headers = $request->headers->all('X-Scope-ID');
            abort_if($scopeId === null || $headers !== [(string) $scopeId], 403);
        }

        foreach (explode('|', $permissions) as $permission) {
            if (app('iam')->can($user, trim($permission), $scopeId)) {
                return $next($request);
            }
        }

        return $request->expectsJson()
            ? response()->json([
                'error' => 'Forbidden',
                'message' => "You do not have the required permissions: {$permissions}"
            ], 403)
            : abort(403, 'Unauthorized');
    }
}
