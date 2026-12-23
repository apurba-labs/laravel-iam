<?php

namespace ApurbaLabs\IAM\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuthorizeManagement
{
    public function handle(Request $request, Closure $next)
    {
        // Also enforce opt-in when a previously enabled route collection is cached.
        abort_unless(config('iam.management_enabled') === true, 404);
        abort_unless($request->user() && Gate::has('iam.manage'), 403);
        Gate::forUser($request->user())->authorize('iam.manage');

        return $next($request);
    }
}
