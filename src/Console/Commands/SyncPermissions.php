<?php

namespace ApurbaLabs\IAM\Console\Commands;

use Illuminate\Console\Command;
use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Services\RBAC\ActionRegistry;
use ApurbaLabs\IAM\Services\RBAC\ResourceRegistry;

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

        $dryRun = (bool) $this->option('dry-run');
        $created = 0;
        $existing = 0;

        foreach ($resources as $resource => $label) {
            foreach ($actions as $action) {
                $slug = "{$resource}.{$action}";
                $description = 'Allow ' . ucfirst($action)
                    . ' on ' . ($label ?: ucfirst($resource));

                if ($dryRun) {
                    if (Permission::where('slug', $slug)->exists()) {
                        $existing++;
                        $this->line("[Dry-Run] Already exists: {$slug}");
                    } else {
                        $created++;
                        $this->line("[Dry-Run] Would create: {$slug}");
                    }

                    continue;
                }

                $permission = Permission::firstOrCreate(
                    ['slug' => $slug],
                    ['description' => $description]
                );

                if ($permission->wasRecentlyCreated) {
                    $created++;
                } else {
                    $existing++;
                }
            }
        }

        if ($dryRun) {
            $this->info("Dry-run complete. Would create: {$created}; existing: {$existing}.");
        } else {
            $this->info("Synchronization complete. Created: {$created}; existing: {$existing}.");
        }

        return self::SUCCESS;
    }
}
