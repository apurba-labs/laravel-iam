<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Facades\IAM;
use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Tests\Support\Models\User;
use ApurbaLabs\IAM\Tests\TestCase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;

class PermissionMatchingTest extends TestCase
{
    public static function grants(): array
    {
        return [
            'exact' => ['feedback.report.export', true],
            'resource wildcard' => ['feedback.report.*', true],
            'resource manage' => ['feedback.report.manage', true],
            'action wildcard' => ['*.export', true],
            'global wildcard' => ['*.*', true],
            'full access' => [null, true],
            'parent wildcard' => ['feedback.*', false],
            'parent manage' => ['feedback.manage', false],
            'sibling resource' => ['feedback.submission.*', false],
            'different action' => ['feedback.report.read', false],
            'different resource' => ['catalog.report.export', false],
            'wrong action wildcard' => ['*.report', false],
        ];
    }

    #[DataProvider('grants')]
    public function test_nested_permission_matching(
        ?string $slug,
        bool $allowed
    ): void {
        config(['iam.gate_integration_enabled' => true]);

        $user = $this->withGrant($slug);
        $permission = 'feedback.report.export';

        $this->assertSame(
            $allowed,
            IAM::can($user, $permission)
        );

        $this->assertSame(
            $allowed,
            Gate::forUser($user)->allows($permission)
        );

        $this->assertSame(
            $allowed,
            IAM::usersWithPermission($permission)->contains('id', $user->id)
        );
    }

    public static function invalidRequests(): array
    {
        return [
            [''],
            ['exportReports'],
            ['feedback..export'],
            ['Feedback.Report.Export'],
            ['feedback.report.*'],
            ['*.export'],
            ['*.*'],
        ];
    }

    #[DataProvider('invalidRequests')]
    public function test_invalid_requests_are_denied_even_with_full_access(
        string $permission
    ): void {
        config(['iam.gate_integration_enabled' => true]);

        foreach ([null, '*.*'] as $slug) {
            $user = $this->withGrant($slug);

            $this->assertFalse(IAM::can($user, $permission));

            $this->assertFalse(
                Gate::forUser($user)->allows($permission)
            );

            $this->assertTrue(
                IAM::usersWithPermission($permission)->isEmpty()
            );
        }
    }

    public function test_native_bare_ability_remains_under_host_control(): void
    {
        config(['iam.gate_integration_enabled' => true]);

        $user = $this->withGrant(null);

        Gate::define('exportReports', fn (User $actor) => true);

        $this->assertFalse(IAM::can($user, 'exportReports'));

        $this->assertTrue(
            Gate::forUser($user)->allows('exportReports')
        );
    }

    private function withGrant(?string $slug): User
    {
        $user = User::factory()->create();

        $role = Role::create([
            'name' => 'Operator ' . $user->id,
            'has_full_access' => $slug === null,
        ]);

        if ($slug !== null) {
            $permission = Permission::firstOrCreate([
                'slug' => $slug,
            ]);

            $role->permissions()->attach($permission->id);
        }

        $user->assignRole($role);

        return $user;
    }
}
