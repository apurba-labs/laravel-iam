<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Tests\Support\Models\User;
use ApurbaLabs\IAM\Tests\TestCase;
use Illuminate\Support\Facades\Gate;

class PermissionHttpValidationTest extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        config([
            'iam.management_enabled' => true,
            'auth.guards.sanctum' => config('auth.guards.api'),
        ]);
    }

    private function authenticateManager(): User
    {
        $user = User::factory()->create();

        Gate::define(
            'iam.manage',
            fn (User $actor) => $actor->is($user)
        );

        $this->actingAs($user, 'sanctum');

        return $user;
    }

    public function test_invalid_slug_creation_returns_validation_error(): void
    {
        $this->authenticateManager();

        $before = Permission::count();

        foreach ([
            'Invoice.Approve',
            'invoice..approve',
            'invoice',
            'feedback.*.export',
            str_repeat('a', 254) . '.b',
        ] as $slug) {
            $this->postJson('/api/iam/permissions', [
                'slug' => $slug,
            ])->assertUnprocessable()
              ->assertJsonValidationErrors('slug');
        }

        $this->assertSame($before, Permission::count());
    }

    public function test_invalid_update_preserves_existing_permission(): void
    {
        $this->authenticateManager();

        $permission = Permission::create([
            'slug' => 'invoice.approve',
        ]);

        $before = $permission->fresh()->toArray();

        $this->patchJson(
            "/api/iam/permissions/{$permission->id}",
            ['slug' => 'invoice..delete']
        )->assertUnprocessable()
         ->assertJsonValidationErrors('slug');

        $this->assertSame(
            $before,
            $permission->fresh()->toArray()
        );
    }

    public function test_valid_nested_slug_uses_canonical_metadata(): void
    {
        $this->authenticateManager();

        $this->postJson('/api/iam/permissions', [
            'slug' => 'feedback.report.export',
            'resource' => 'incorrect',
            'action' => 'incorrect',
        ])->assertCreated()
          ->assertJsonPath('resource', 'feedback.report')
          ->assertJsonPath('action', 'export');

        $this->assertDatabaseHas('iam_permissions', [
            'slug' => 'feedback.report.export',
            'resource' => 'feedback.report',
            'action' => 'export',
        ]);
    }

    public function test_wildcard_grants_can_be_created(): void
    {
        $this->authenticateManager();

        foreach ([
            'feedback.report.*',
            '*.export',
            '*.*',
        ] as $slug) {
            $this->postJson('/api/iam/permissions', [
                'slug' => $slug,
            ])->assertCreated()
              ->assertJsonPath('slug', $slug);
        }
    }

    public function test_check_rejects_invalid_and_wildcard_requests(): void
    {
        $user = $this->authenticateManager();

        $user->assignRole(Role::create([
            'name' => 'Root',
            'has_full_access' => true,
        ]));

        foreach ([
            'exportReports',
            'feedback..export',
            'feedback.report.*',
            '*.export',
            '*.*',
        ] as $permission) {
            $this->postJson('/api/iam/check', [
                'permission' => $permission,
            ])->assertUnprocessable()
              ->assertJsonValidationErrors('permission');
        }
    }

    public function test_check_accepts_concrete_permission(): void
    {
        $user = $this->authenticateManager();

        $this->postJson('/api/iam/check', [
            'permission' => 'feedback.report.export',
        ])->assertOk()
          ->assertJsonPath('allowed', false);

        $user->assignRole(Role::create([
            'name' => 'Root',
            'has_full_access' => true,
        ]));

        $this->postJson('/api/iam/check', [
            'permission' => 'feedback.report.export',
        ])->assertOk()
          ->assertJsonPath('allowed', true);
    }
}
