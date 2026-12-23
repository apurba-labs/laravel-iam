<?php

namespace ApurbaLabs\IAM\Console\Commands;

use Illuminate\Console\Command;
use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Services\RBAC\ActionRegistry;
use ApurbaLabs\IAM\Services\RBAC\ResourceRegistry;
use ApurbaLabs\IAM\Services\RBAC\PermissionSlug;

class SyncPermissions extends Command
{
    protected $signature = 'iam:sync-permissions {--dry-run : Only show what will be created without saving}';

    protected $description = 'Sync registered resources and actions into the iam_permissions table';

    public function handle(): int
    {
        $resources = app(ResourceRegistry::class)->all();
        $actions = app(ActionRegistry::class)->all();

        if (empty($resources)) {
            $this->warn('No resources registered. Use IAM::registerResources() in your AppServiceProvider.');

            return self::SUCCESS;
        }

        $definitions = [];

        // Validate the entire registry before performing any writes.
        foreach ($resources as $resource => $label) {
            foreach ($actions as $action) {
                if (!is_string($action)) {
                    $this->error('Invalid registered permission action.');

                    return self::FAILURE;
                }

                $resource = (string) $resource;
                $slug = "{$resource}.{$action}";

                if (
                    !PermissionSlug::valid($slug)
                    || PermissionSlug::split($slug) !== [$resource, $action]
                ) {
                    $this->error("Invalid registered permission: {$slug}");

                    return self::FAILURE;
                }

                $definitions[$slug] = 'Allow ' . ucfirst($action)
                    . ' on ' . ($label ?: ucfirst($resource));
            }
        }

        if ($this->option('dry-run')) {
            return $this->preview($definitions);
        }

        [$created, $existing] = (new Permission())
            ->getConnection()
            ->transaction(function () use ($definitions): array {
                $created = 0;
                $existing = 0;

                foreach ($definitions as $slug => $description) {
                    $permission = Permission::firstOrCreate(
                        ['slug' => $slug],
                        ['description' => $description]
                    );

                    if ($permission->slug !== $slug) {
                        throw new \RuntimeException(
                            "Permission slug collision: {$slug}"
                        );
                    }

                    if ($permission->wasRecentlyCreated) {
                        $created++;
                    } else {
                        $existing++;
                    }
                }

                return [$created, $existing];
            });

        $this->info("Synchronization complete. Created: {$created}; existing: {$existing}.");

        return self::SUCCESS;
    }

    private function preview(array $definitions): int
    {
        $created = 0;
        $existing = 0;

        foreach ($definitions as $slug => $description) {
            $permission = Permission::where('slug', $slug)->first();

            if ($permission !== null) {
                if ($permission->slug !== $slug) {
                    $this->error("Permission slug collision: {$slug}");

                    return self::FAILURE;
                }

                $existing++;
                $this->line("[Dry-Run] Already exists: {$slug}");
            } else {
                $created++;
                $this->line("[Dry-Run] Would create: {$slug}");
            }
        }

        $this->info("Dry-run complete. Would create: {$created}; existing: {$existing}.");

        return self::SUCCESS;
    }
}
