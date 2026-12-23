<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Tests\Support\Models\User;
use ApurbaLabs\IAM\Tests\TestCase;
use Illuminate\Support\Facades\Gate;

class ManagementSecurityTest extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);
        config(['iam.management_enabled' => true, 'auth.guards.sanctum' => config('auth.guards.api')]);
    }

    public function test_authentication_and_explicit_gate_are_required(): void
    {
        $this->getJson('/api/iam/roles')->assertUnauthorized();
        $user = User::factory()->create();
        $user->assignRole(Role::create(['name' => 'Root', 'has_full_access' => true]));
        $this->actingAs($user, 'sanctum')->getJson('/api/iam/roles')->assertForbidden();
        Gate::define('iam.manage', fn (User $actor) => false);
        $this->getJson('/api/iam/roles')->assertForbidden();
    }

    public function test_denials_leave_assignments_and_roles_unchanged(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        Gate::define('iam.manage', fn (User $actor) => $actor->is($admin));
        $role = Role::create(['name' => 'Staff']);
        $root = Role::create(['name' => 'Root', 'is_system' => true, 'has_full_access' => true]);
        $permission = Permission::create(['slug' => '*.*']);
        $this->actingAs($user, 'sanctum');
        $payload = ['name' => 'Owner', 'has_full_access' => true, 'is_system' => true];
        $this->postJson('/api/iam/roles', $payload)->assertForbidden();
        $this->patchJson("/api/iam/roles/{$role->id}", $payload)->assertForbidden();
        foreach ([$user, $admin] as $target) {
            $uri = "/api/iam/users/{$target->id}/roles";
            $this->getJson($uri)->assertForbidden();
            $this->postJson($uri, ['roles' => [$root->id], 'user_id' => $admin->id])->assertForbidden();
        }
        $this->postJson("/api/iam/roles/{$role->id}/permissions", ['permissions' => [$permission->id]])->assertForbidden();
        $this->postJson('/api/iam/scopes', ['type' => 'site', 'value' => 'A'])->assertForbidden();
        $this->assertDatabaseCount('iam_roles', 2);
        $this->assertDatabaseHas('iam_roles', ['name' => 'Staff', 'has_full_access' => false]);
        foreach (['iam_scopes', 'iam_user_role', 'iam_role_permission'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_admin_can_manage_regular_roles_but_cannot_strip_system_protection(): void
    {
        $admin = User::factory()->create();
        Gate::define('iam.manage', fn (User $actor) => $actor->is($admin));
        $this->actingAs($admin, 'sanctum');
        $id = $this->postJson('/api/iam/roles', ['name' => 'Staff'])->assertCreated()->json('id');
        $this->patchJson("/api/iam/roles/$id", ['name' => 'Team'])->assertOk();
        $this->postJson("/api/iam/users/{$admin->id}/roles", ['roles' => [$id]])->assertOk();
        $this->assertTrue($admin->hasRole('Team'));
        $role = Role::create(['name' => 'Protected', 'is_system' => true]);
        $uri = "/api/iam/roles/{$role->id}";
        $this->patchJson($uri, ['name' => 'Changed', 'is_system' => false, 'has_full_access' => true])->assertForbidden();
        $this->postJson("$uri/permissions", ['permissions' => []])->assertForbidden();
        $permission = Permission::create(['slug' => 'invoice.view']);
        $role->permissions()->attach($permission);
        $path = "/api/iam/permissions/{$permission->id}";
        $this->patchJson($path, ['slug' => '*.*'])->assertForbidden();
        $this->deleteJson($path)->assertForbidden();
        $this->assertSame('invoice.view', $permission->fresh()->slug);
        $this->postJson('/api/iam/check', ['permission' => 'invoice.view', 'scope_id' => 0])->assertStatus(422);
        $this->assertTrue($role->fresh()->is_system);
        $this->assertFalse($role->fresh()->has_full_access);
        config(['iam.management_enabled' => false]);
        $this->getJson('/api/iam/roles')->assertNotFound();
    }
}
