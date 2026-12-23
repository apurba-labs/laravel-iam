<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Services\RBAC\ActionRegistry;
use ApurbaLabs\IAM\Services\RBAC\ResourceRegistry;
use ApurbaLabs\IAM\Tests\TestCase;

class PermissionSynchronizationTest extends TestCase
{
    private function registerResource(): int
    {
        app(ResourceRegistry::class)->register('invoice', 'Invoices');
        app(ActionRegistry::class)->register(['export']);

        return count(app(ActionRegistry::class)->all());
    }

    public function test_sync_creates_permissions_using_canonical_slugs(): void
    {
        $expected = $this->registerResource();
        $before = Permission::count();

        $this->artisan('iam:sync-permissions')
            ->assertExitCode(0);

        $this->assertSame($before + $expected, Permission::count());

        $permission = Permission::where('slug', 'invoice.export')
            ->firstOrFail();

        $this->assertSame('invoice', $permission->resource);
        $this->assertSame('export', $permission->action);
        $this->assertSame('Invoice Export', $permission->name);
        $this->assertSame('Allow Export on Invoices', $permission->description);
    }

    public function test_repeated_sync_preserves_existing_permission_and_role_mapping(): void
    {
        $this->registerResource();

        $permission = Permission::create([
            'slug' => 'invoice.export',
            'name' => 'Custom Export Name',
            'description' => 'Custom description',
        ]);

        $role = Role::create(['name' => 'Invoice Manager']);
        $role->permissions()->attach($permission->id);

        $this->artisan('iam:sync-permissions')->assertExitCode(0);

        $count = Permission::count();

        $this->artisan('iam:sync-permissions')->assertExitCode(0);

        $this->assertSame($count, Permission::count());

        $stored = Permission::where('slug', 'invoice.export')
            ->firstOrFail();

        $this->assertSame($permission->id, $stored->id);
        $this->assertSame('Custom Export Name', $stored->name);
        $this->assertSame('Custom description', $stored->description);
        $this->assertTrue($role->permissions()->whereKey($stored->id)->exists());
    }

    public function test_dry_run_does_not_create_or_modify_permissions(): void
    {
        $this->registerResource();

        Permission::create([
            'slug' => 'invoice.export',
            'name' => 'Custom Export Name',
        ]);

        $before = Permission::orderBy('id')->get()->toArray();

        $this->artisan('iam:sync-permissions', ['--dry-run' => true])
            ->expectsOutput('[Dry-Run] Would create: invoice.create')
            ->expectsOutput('[Dry-Run] Already exists: invoice.export')
            ->assertExitCode(0);

        $this->assertSame(
            $before,
            Permission::orderBy('id')->get()->toArray()
        );
    }

    public function test_sync_without_registered_resources_is_safe(): void
    {
        $before = Permission::count();

        $this->artisan('iam:sync-permissions')
            ->assertExitCode(0);

        $this->assertSame($before, Permission::count());
    }
}
