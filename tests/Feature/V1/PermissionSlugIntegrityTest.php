<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Database\Seeders\IAMTestDataSeeder;
use ApurbaLabs\IAM\Exceptions\InvalidPermissionException;
use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Tests\TestCase;

class PermissionSlugIntegrityTest extends TestCase
{
    public function test_nested_slug_derives_canonical_metadata(): void
    {
        $permission = Permission::create([
            'slug' => 'feedback.report.export',
            'resource' => 'incorrect',
            'action' => 'incorrect',
        ])->fresh();

        $this->assertSame('feedback.report', $permission->resource);
        $this->assertSame('export', $permission->action);
        $this->assertSame('Feedback Report Export', $permission->name);
    }

    public function test_slug_update_recalculates_metadata(): void
    {
        $permission = Permission::create([
            'slug' => 'invoice.view',
            'name' => 'Custom Permission Name',
        ]);

        $role = Role::create(['name' => 'Operator']);
        $role->permissions()->attach($permission->id);

        $permission->update([
            'slug' => 'feedback.report.export',
        ]);

        $stored = $permission->fresh();

        $this->assertSame($permission->id, $stored->id);
        $this->assertSame('feedback.report', $stored->resource);
        $this->assertSame('export', $stored->action);
        $this->assertSame('Custom Permission Name', $stored->name);
        $this->assertTrue(
            $role->permissions()->whereKey($stored->id)->exists()
        );
    }

    public function test_metadata_cannot_diverge_from_slug(): void
    {
        $permission = Permission::create([
            'slug' => 'invoice.approve',
        ]);

        $permission->update([
            'resource' => 'other',
            'action' => 'delete',
        ]);

        $stored = $permission->fresh();

        $this->assertSame('invoice', $stored->resource);
        $this->assertSame('approve', $stored->action);
    }

    public function test_invalid_slug_creation_is_rejected(): void
    {
        $this->expectException(InvalidPermissionException::class);

        Permission::create(['slug' => 'Invoice..Approve']);
    }

    public function test_invalid_slug_update_preserves_stored_permission(): void
    {
        $permission = Permission::create([
            'slug' => 'invoice.approve',
        ]);

        try {
            $permission->update(['slug' => 'invoice..approve']);

            $this->fail('Invalid slug update was accepted.');
        } catch (InvalidPermissionException $exception) {
            $stored = $permission->fresh();

            $this->assertSame('invoice.approve', $stored->slug);
            $this->assertSame('invoice', $stored->resource);
            $this->assertSame('approve', $stored->action);
        }
    }

    public function test_example_seeder_uses_valid_permission_slugs(): void
    {
        $this->seed(IAMTestDataSeeder::class);

        foreach (['invoice.approve', 'invoice.*', '*.*'] as $slug) {
            $this->assertDatabaseHas('iam_permissions', [
                'slug' => $slug,
            ]);
        }

        $admin = Role::where('slug', 'admin')->firstOrFail();
        $manager = Role::where('slug', 'manager')->firstOrFail();

        $this->assertTrue(
            $admin->permissions()->where('slug', '*.*')->exists()
        );

        $this->assertTrue(
            $manager->permissions()->where('slug', 'invoice.approve')->exists()
        );
    }
}
