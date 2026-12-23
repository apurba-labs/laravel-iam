<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Facades\IAM;
use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Tests\Support\Models\User;
use ApurbaLabs\IAM\Tests\TestCase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;

class ScopeIsolationTest extends TestCase
{
    private function grant(?string $slug, ?int $scope): array
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Role' . $user->id, 'has_full_access' => $slug === null]);
        if ($slug !== null) {
            $role->permissions()->attach(Permission::firstOrCreate(['slug' => $slug]));
        }
        $user->assignRole($role, $scope);

        return [$user, $role];
    }

    public static function assignments(): iterable
    {
        foreach (['invoice.view', 'invoice.*', '*.view', '*.*', 'invoice.manage', null] as $slug) {
            $grant = $slug ?? 'full access';
            yield "$grant globally" => [$slug, null];
            yield "$grant in scope 7" => [$slug, 7];
        }
    }

    #[DataProvider('assignments')]
    public function test_assignment_matrix(?string $slug, ?int $assignment): void
    {
        config(['iam.gate_integration_enabled' => true]);

        [$user, $role] = $this->grant($slug, $assignment);

        foreach ([null, '7', 8] as $scope) {
            $expected = $assignment === null || $scope === '7';
            $context = 'requested scope ' . ($scope ?? 'global');
            $this->assertSame($expected, IAM::can($user, 'invoice.view', $scope), "Facade, $context");
            $this->assertSame($expected, Gate::forUser($user)->allows('invoice.view', $scope), "Gate, $context");
            $this->assertSame(
                $expected,
                IAM::usersWithPermission('invoice.view', $scope)->contains($user),
                "Permission lookup, $context"
            );
            $this->assertSame(
                $expected,
                IAM::usersWithRole($role->slug, $scope)->contains($user),
                "Role lookup, $context"
            );
            $this->assertSame($expected, $user->hasRole($role->slug, $scope), "Role check, $context");
        }
    }

    public function test_user_without_assignments_receives_no_grants(): void
    {
        config(['iam.gate_integration_enabled' => true]);

        [, $role] = $this->grant('*.*', null);
        $user = User::factory()->create();

        foreach ([null, 7] as $scope) {
            $this->assertFalse(IAM::can($user, 'invoice.view', $scope));
            $this->assertFalse(Gate::forUser($user)->allows('invoice.view', $scope));
            $this->assertFalse(IAM::usersWithPermission('invoice.view', $scope)->contains($user));
            $this->assertFalse(IAM::usersWithRole($role->slug, $scope)->contains($user));
            $this->assertFalse($user->hasRole($role->slug, $scope));
        }
    }

    public function test_global_check_excludes_scoped_grants(): void
    {
        [$user] = $this->grant('invoice.*', 7);
        $this->assertFalse(IAM::can($user, 'invoice.view'));
        $this->actingAs($user)->getJson('/test/invoices')->assertForbidden();
        $this->withHeader('X-Scope-ID', '7')->getJson('/test/invoices')->assertForbidden();

        app('router')->get('/test/site-seven', fn () => 'allowed')
            ->middleware([BindSiteSeven::class, 'iam:invoice.view']);
        $this->getJson('/test/site-seven')->assertOk();
        $this->withHeader('X-Scope-ID', '8')->getJson('/test/site-seven')->assertForbidden();
        $this->withHeader('X-Scope-ID', '8')->getJson('/test/invoices')->assertForbidden();
    }

    public function test_invalid_scope_denies_even_global_full_access(): void
    {
        config(['iam.gate_integration_enabled' => true]);

        [$user] = $this->grant(null, null);
        foreach (['', '0', '07', '7e0', ' 7', '7,8', '999999999999999999999', -1, false, 7.0, [], [7]] as $bad) {
            $this->assertFalse(IAM::can($user, 'invoice.view', $bad));
            $this->assertFalse(Gate::forUser($user)->allows('invoice.view', [$bad]));
        }
        $this->actingAs($user)->withHeader('X-Scope-ID', 'bad')->getJson('/test/invoices')->assertForbidden();
    }

    public function test_moving_a_grant_out_of_global_scope_revokes_global_access(): void
    {
        [$user, $role] = $this->grant('invoice.view', null);
        $this->assertTrue(IAM::can($user, 'invoice.view'));
        $user->syncRoles([$role->id], 7);
        $this->assertTrue(IAM::can($user, 'invoice.view'));
        $user->removeRole($role);
        $this->assertFalse(IAM::can($user, 'invoice.view'));
        $this->assertTrue(IAM::can($user, 'invoice.view', 7));
        $this->expectException(\InvalidArgumentException::class);
        $user->assignRole($role, '0');
    }

    public function test_mapping_revocation_is_immediate(): void
    {
        [$user, $role] = $this->grant('invoice.view', 7);
        $this->assertTrue(IAM::can($user, 'invoice.view', 7));
        $role->permissions()->detach();
        $this->assertFalse(IAM::can($user, 'invoice.view', 7));
    }
}

class BindSiteSeven
{
    public function handle($request, $next)
    {
        $request->attributes->set('iam_scope_id', 7);

        return $next($request);
    }
}
