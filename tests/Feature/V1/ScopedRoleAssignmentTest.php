<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Facades\IAM;
use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Tests\Support\Models\User;
use ApurbaLabs\IAM\Tests\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

class ScopedRoleAssignmentTest extends TestCase
{
    private function assignments(User $user): array
    {
        return $user->roles()
            ->get()
            ->map(fn (Role $role) => [
                'role_id' => (int) $role->id,
                'scope_id' => $role->pivot->scope_id === null
                    ? null
                    : (int) $role->pivot->scope_id,
            ])
            ->sortBy(fn (array $row) => [
                $row['role_id'],
                $row['scope_id'] ?? 0,
            ])
            ->values()
            ->all();
    }

    public function test_same_role_can_exist_in_multiple_scopes(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Manager']);

        $user->assignRole($role)
            ->assignRole($role, 101)
            ->assignRole($role, 102);

        $this->assertSame([
            ['role_id' => $role->id, 'scope_id' => null],
            ['role_id' => $role->id, 'scope_id' => 101],
            ['role_id' => $role->id, 'scope_id' => 102],
        ], $this->assignments($user));
    }

    public function test_repeated_assignments_are_idempotent(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Manager']);

        foreach ([null, 101, '101', 102] as $scope) {
            $user->assignRole($role, $scope);
            $user->assignRole($role, $scope);
        }

        $this->assertCount(3, $this->assignments($user));
    }

    public function test_removal_targets_only_the_requested_scope(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Manager']);

        $user->assignRole($role)
            ->assignRole($role, 101)
            ->assignRole($role, 102);

        $user->removeRole($role, 101);

        $this->assertSame([
            ['role_id' => $role->id, 'scope_id' => null],
            ['role_id' => $role->id, 'scope_id' => 102],
        ], $this->assignments($user));

        $user->removeRole($role);

        $this->assertSame([
            ['role_id' => $role->id, 'scope_id' => 102],
        ], $this->assignments($user));

        $user->removeRole($role, 101);

        $this->assertCount(1, $this->assignments($user));
    }

    public function test_sync_replaces_only_roles_in_target_scope(): void
    {
        $user = User::factory()->create();

        $manager = Role::create(['name' => 'Manager']);
        $viewer = Role::create(['name' => 'Viewer']);

        $user->assignRole($manager)
            ->assignRole($manager, 101)
            ->assignRole($manager, 102);

        $user->syncRoles([$viewer->id, $viewer->id], 101);

        $this->assertSame([
            ['role_id' => $manager->id, 'scope_id' => null],
            ['role_id' => $manager->id, 'scope_id' => 102],
            ['role_id' => $viewer->id, 'scope_id' => 101],
        ], $this->assignments($user));
    }

    public function test_empty_sync_clears_only_target_scope(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Manager']);

        $user->assignRole($role)
            ->assignRole($role, 101)
            ->assignRole($role, 102);

        $user->syncRoles([], 101);

        $this->assertCount(2, $this->assignments($user));

        $user->syncRoles([]);

        $this->assertSame([
            ['role_id' => $role->id, 'scope_id' => 102],
        ], $this->assignments($user));
    }

    public function test_invalid_role_preserves_all_assignments(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Manager']);
        $viewer = Role::create(['name' => 'Viewer']);

        $user->assignRole($role)
            ->assignRole($role, 101);

        $before = $this->assignments($user);

        try {
            $user->syncRoles([$viewer->id, 999999], 101);

            $this->fail('Unknown role was accepted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame(
                $before,
                $this->assignments($user)
            );
        }
    }

    public static function invalidScopes(): array
    {
        return [
            [0],
            [-1],
            ['01'],
            ['1e2'],
            [false],
            [1.0],
            [[]],
            [''],
        ];
    }

    #[DataProvider('invalidScopes')]
    public function test_invalid_scope_cannot_modify_assignments(
        mixed $scope
    ): void {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Manager']);

        $user->assignRole($role)
            ->assignRole($role, 101);

        $before = $this->assignments($user);

        $operations = [
            fn () => $user->assignRole($role, $scope),
            fn () => $user->removeRole($role, $scope),
            fn () => $user->syncRoles([], $scope),
        ];

        foreach ($operations as $operation) {
            try {
                $operation();

                $this->fail('Invalid scope was accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame(
                    $before,
                    $this->assignments($user)
                );
            }
        }
    }

    public function test_global_revocation_preserves_scoped_authority(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Manager']);

        $role->permissions()->attach(
            Permission::create(['slug' => 'feedback.report.export'])
        );

        $user->assignRole($role)
            ->assignRole($role, 101)
            ->assignRole($role, 102);

        $permission = 'feedback.report.export';

        $this->assertTrue(IAM::can($user, $permission));
        $this->assertTrue(IAM::can($user, $permission, 103));

        $user->removeRole($role);

        $this->assertFalse(IAM::can($user, $permission));
        $this->assertTrue(IAM::can($user, $permission, 101));
        $this->assertTrue(IAM::can($user, $permission, 102));
        $this->assertFalse(IAM::can($user, $permission, 103));

        $user->removeRole($role, 101);

        $this->assertFalse(IAM::can($user, $permission, 101));
        $this->assertTrue(IAM::can($user, $permission, 102));
    }

    public function test_unsaved_user_cannot_receive_roles(): void
    {
        $user = new User();
        $role = Role::create(['name' => 'Manager']);

        $this->expectException(InvalidArgumentException::class);

        $user->assignRole($role);
    }

    public function test_assignment_invalidates_loaded_relationship(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Manager']);

        $user->load('roles');

        $this->assertCount(0, $user->roles);

        $user->assignRole($role, 101);

        $this->assertFalse($user->relationLoaded('roles'));
        $this->assertCount(1, $user->roles);

        $user->removeRole($role, 101);

        $this->assertFalse($user->relationLoaded('roles'));
        $this->assertCount(0, $user->roles);
    }
}
