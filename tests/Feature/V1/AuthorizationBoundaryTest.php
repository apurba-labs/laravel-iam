<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Facades\IAM;
use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Tests\Support\Models\User;
use ApurbaLabs\IAM\Tests\TestCase;
use Illuminate\Foundation\Auth\User as NativeUser;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;

class AuthorizationBoundaryTest extends TestCase
{
    public static function broadGrants(): array
    {
        return [
            'full access' => [null],
            'all permissions' => ['*.*'],
            'resource wildcard' => ['billing.*'],
        ];
    }

    #[DataProvider('broadGrants')]
    public function test_registered_host_gate_owns_its_decision(?string $slug): void
    {
        config(['iam.gate_integration_enabled' => true]);

        $user = $this->withGrant($slug);
        Gate::define('billing.export', fn (User $actor) => false);
        $gate = Gate::forUser($user);

        $this->assertTrue(IAM::can($user, 'billing.export'));
        $this->assertFalse($gate->allows('billing.export'));
        $this->assertFalse($gate->allows('billing.export', 7));
        $this->assertTrue($gate->allows('billing.view', 7));
        $this->assertFalse($gate->allows('iam.manage'));
    }

    #[DataProvider('broadGrants')]
    public function test_policy_arguments_remain_under_host_control(?string $slug): void
    {
        config(['iam.gate_integration_enabled' => true]);

        $user = $this->withGrant($slug);
        Gate::policy(Role::class, HostRolePolicy::class);
        $gate = Gate::forUser($user);

        $this->assertFalse($gate->allows('delete', Role::firstOrFail()));
        $this->assertFalse($gate->allows('create', Role::class));
        $this->assertTrue($gate->allows('view', Role::firstOrFail()));
    }

    public function test_exact_iam_grant_cannot_override_a_native_denial(): void
    {
        config(['iam.gate_integration_enabled' => true]);

        $user = $this->withGrant('billing.export');
        Gate::define('billing.export', fn (User $actor) => false);

        $this->assertTrue(IAM::can($user, 'billing.export'));
        $this->assertFalse(Gate::forUser($user)->allows('billing.export'));
    }

    public function test_unregistered_bare_ability_is_not_granted_by_iam(): void
    {
        config(['iam.gate_integration_enabled' => true]);

        $user = $this->withGrant('*.*');

        $this->assertFalse(Gate::has('exportReports'));
        $this->assertFalse(Gate::forUser($user)->allows('exportReports'));
    }

    public function test_host_can_allow_an_ability_without_an_iam_assignment(): void
    {
        $user = User::factory()->create();
        Gate::define('billing.export', fn (User $actor) => $actor->is($user));

        $this->assertFalse(IAM::can($user, 'billing.export'));
        $this->assertTrue(Gate::forUser($user)->allows('billing.export'));
    }

    public function test_native_user_receives_forbidden(): void
    {
        $this->actingAs(new NativeUser())->getJson('/test/invoices')->assertForbidden();
    }

    public function test_native_user_cannot_render_iam_content(): void
    {
        $this->actingAs(new NativeUser());
        $this->assertSame('no', trim(Blade::render("@iam('invoice.view') yes @else no @endiam")));
    }

    public function test_native_role_method_does_not_opt_into_iam(): void
    {
        $this->actingAs(new class extends NativeUser {
            public function hasRole(string $role): bool
            {
                return true;
            }
        });
        $this->assertSame('no', trim(Blade::render("@role('admin') yes @else no @endrole")));
    }

    #[DataProvider('broadGrants')]
    public function test_gate_bridge_is_disabled_by_default(?string $slug): void
    {
        $this->assertFalse(config('iam.gate_integration_enabled'));

        $user = $this->withGrant($slug);

        $this->assertTrue(IAM::can($user, 'billing.export'));
        $this->assertFalse(Gate::forUser($user)->allows('billing.export'));
        $this->assertFalse($user->can('billing.export'));
        $this->assertFalse(Gate::forUser($user)->allows('exportReports'));
    }

    public function test_exact_permission_requires_gate_opt_in(): void
    {
        $user = $this->withGrant('billing.export');

        $this->assertTrue(IAM::can($user, 'billing.export'));
        $this->assertFalse(Gate::forUser($user)->allows('billing.export'));

        config(['iam.gate_integration_enabled' => true]);

        $this->assertTrue(Gate::forUser($user)->allows('billing.export'));
    }

    private function withGrant(?string $slug): User
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Operator', 'has_full_access' => $slug === null]);
        if ($slug !== null) {
            $role->permissions()->attach(Permission::create(['slug' => $slug]));
        }
        $user->assignRole($role);

        return $user;
    }
}

class HostRolePolicy
{
    public function delete(User $user, Role $role): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function view(User $user, Role $role): bool
    {
        return true;
    }
}
