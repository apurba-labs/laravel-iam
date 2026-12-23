<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Tests\Support\Models\User;
use ApurbaLabs\IAM\Tests\TestCase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class GlobalAssignmentConstraintTest extends TestCase
{
    private function migration()
    {
        return require dirname(__DIR__, 3)
            . '/database/migrations/'
            . '2026_12_23_220000_enforce_iam_global_assignment_uniqueness.php';
    }

    private function assignment(?int $scope = null): array
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Manager']);

        return [
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_id' => $scope,
        ];
    }

    private function snapshot(): array
    {
        return DB::table('iam_user_role')
            ->orderBy('user_id')
            ->orderBy('role_id')
            ->orderBy('scope_id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    private function assertDuplicateRejected(array $assignment): void
    {
        $before = $this->snapshot();

        try {
            DB::table('iam_user_role')->insert($assignment);

            $this->fail('Duplicate assignment was accepted.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'UNIQUE constraint failed',
                $exception->getMessage()
            );
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_duplicate_global_assignment_is_rejected(): void
    {
        $assignment = $this->assignment();

        DB::table('iam_user_role')->insert($assignment);

        $this->assertDuplicateRejected($assignment);
    }

    public function test_duplicate_scoped_assignment_is_rejected(): void
    {
        $assignment = $this->assignment(101);

        DB::table('iam_user_role')->insert($assignment);

        $this->assertDuplicateRejected($assignment);
    }

    public function test_global_and_scoped_assignments_can_coexist(): void
    {
        $assignment = $this->assignment();

        DB::table('iam_user_role')->insert([
            $assignment,
            array_replace($assignment, ['scope_id' => 101]),
            array_replace($assignment, ['scope_id' => 102]),
        ]);

        $this->assertCount(3, $this->snapshot());

        $this->assertDuplicateRejected($assignment);

        $this->assertDuplicateRejected(
            array_replace($assignment, ['scope_id' => 101])
        );
    }

    public function test_global_assignments_allow_distinct_users_and_roles(): void
    {
        $assignment = $this->assignment();

        $otherUser = User::factory()->create();
        $otherRole = Role::create(['name' => 'Viewer']);

        DB::table('iam_user_role')->insert([
            $assignment,
            array_replace($assignment, [
                'user_id' => $otherUser->id,
            ]),
            array_replace($assignment, [
                'role_id' => $otherRole->id,
            ]),
        ]);

        $this->assertCount(3, $this->snapshot());
    }

    public function test_migration_round_trip_preserves_assignments(): void
    {
        $assignment = $this->assignment();

        DB::table('iam_user_role')->insert([
            $assignment,
            array_replace($assignment, ['scope_id' => 101]),
        ]);

        $before = $this->snapshot();

        $migration = $this->migration();

        $migration->down();

        $this->assertSame($before, $this->snapshot());

        // Existing scoped uniqueness must survive rollback.
        $this->assertDuplicateRejected(
            array_replace($assignment, ['scope_id' => 101])
        );

        $migration->up();

        $this->assertSame($before, $this->snapshot());

        $this->assertDuplicateRejected($assignment);
    }

    public function test_legacy_duplicates_block_upgrade_without_data_loss(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $migration = $this->migration();

        $assignment = $this->assignment();

        $migration->down();

        try {
            DB::table('iam_user_role')->insert([
                $assignment,
                $assignment,
                array_replace($assignment, ['scope_id' => 101]),
            ]);

            $before = $this->snapshot();

            try {
                $migration->up();

                $this->fail('Migration accepted duplicate global assignments.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString(
                    'Duplicate IAM global role assignments detected',
                    $exception->getMessage()
                );
            }

            $this->assertSame($before, $this->snapshot());
        } finally {
            // Clean up synthetic global assignments only.
            DB::table('iam_user_role')
                ->where('user_id', $assignment['user_id'])
                ->where('role_id', $assignment['role_id'])
                ->whereNull('scope_id')
                ->delete();

            // Restore the schema expected by Testbench.
            $migration->up();
        }

        $this->assertDatabaseHas(
            'iam_user_role',
            array_replace($assignment, ['scope_id' => 101])
        );
    }
}
