<?php

namespace ApurbaLabs\IAM\Providers;

use ApurbaLabs\IAM\Console\Commands\SyncPermissions;
use ApurbaLabs\IAM\Contracts\Authorizable;
use ApurbaLabs\IAM\IAMManager;
use ApurbaLabs\IAM\Middleware\CheckPermission;
use ApurbaLabs\IAM\Services\RBAC\ActionRegistry;
use ApurbaLabs\IAM\Services\RBAC\AssignmentScope;
use ApurbaLabs\IAM\Services\RBAC\PermissionResolver;
use ApurbaLabs\IAM\Services\RBAC\ResourceRegistry;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class IAMServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/iam.php', 'iam');

        $this->app->singleton(ResourceRegistry::class);
        $this->app->singleton(ActionRegistry::class);

        $this->app->singleton('iam', function ($app) {
            return new IAMManager(
                $app->make(ResourceRegistry::class),
                $app->make(ActionRegistry::class),
                new PermissionResolver()
            );
        });
        $this->app['router']->aliasMiddleware('iam', CheckPermission::class);
    }

    public function boot()
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
        if (config('iam.management_enabled') === true) {
            $this->loadRoutesFrom(__DIR__ . '/../../routes/api.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/iam.php' => config_path('iam.php'),
            ], 'iam-config');

            $this->commands([SyncPermissions::class]);
        }

        Gate::before(function ($user, $ability, array $arguments): ?bool {
            if (config('iam.gate_integration_enabled') !== true) {
                return null;
            }

            // Explicit host abilities take precedence even over IAM full access.
            if (!$user instanceof Authorizable || $ability === 'iam.manage' || Gate::has($ability)) {
                return null;
            }

            // Only unregistered abilities with zero or one scope argument use IAM.
            if (!array_is_list($arguments) || count($arguments) > 1) {
                return null;
            }

            $scopeId = $arguments[0] ?? null;
            if (!AssignmentScope::valid($scopeId)) {
                return null;
            }

            return app('iam')->can($user, $ability, $scopeId) ? true : null;
        });

        $this->registerBladeDirectives();
    }

    protected function registerBladeDirectives()
    {
        Blade::if('iam', function ($permission, $scopeId = null): bool {
            $user = auth()->user();

            return $user instanceof Authorizable && app('iam')->can($user, $permission, $scopeId);
        });

        Blade::if('role', function ($role, $scopeId = null): bool {
            $user = auth()->user();

            return $user instanceof Authorizable
                && method_exists($user, 'hasRole')
                && $user->hasRole($role, $scopeId);
        });
    }
}
