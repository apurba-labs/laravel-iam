<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Tests\TestCase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RolePermissionConstraintTest extends TestCase
{
    private function migration()
    {
        return require dirname(__DIR__, 3)
            . '/database/migrations/'
            . '2026_12_23_210000_enforce_iam_role_permission_uniqueness.php';
    }

    private function mapping(): array
    {
        $role = Role::create(['name' => 'Manager']);

        $permission = Permission::create([
            'slug' => 'feedback.report.export',
        ]);

        return [
            'role_id' => $role->id,
            'permission_id' => $permission->id,
        ];
    }

    private function snapshot(): array
    {
        return DB::table('iam_role_permission')
            ->orderBy('role_id')
            ->orderBy('permission_id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    public function test_duplicate_mapping_is_rejected(): void
    {
        $mapping = $this->mapping();

        DB::table('iam_role_permission')->insert($mapping);

        $before = $this->snapshot();

        try {
            DB::table('iam_role_permission')->insert($mapping);

            $this->fail('Duplicate mapping was accepted.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'UNIQUE constraint failed',
                $exception->getMessage()
            );
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_distinct_mappings_are_allowed(): void
    {
        $mapping = $this->mapping();

        $otherRole = Role::create(['name' => 'Viewer']);

        $otherPermission = Permission::create([
            'slug' => 'feedback.report.read',
        ]);

        DB::table('iam_role_permission')->insert([
            $mapping,
            [
                'role_id' => $otherRole->id,
                'permission_id' => $mapping['permission_id'],
            ],
            [
                'role_id' => $mapping['role_id'],
                'permission_id' => $otherPermission->id,
            ],
        ]);

        $this->assertDatabaseHas('iam_role_permission', $mapping);

        $this->assertDatabaseHas('iam_role_permission', [
            'role_id' => $otherRole->id,
            'permission_id' => $mapping['permission_id'],
        ]);

        $this->assertDatabaseHas('iam_role_permission', [
            'role_id' => $mapping['role_id'],
            'permission_id' => $otherPermission->id,
        ]);
    }

    public function test_migration_round_trip_preserves_mappings(): void
    {
        $mapping = $this->mapping();

        DB::table('iam_role_permission')->insert($mapping);

        $before = $this->snapshot();

        $migration = $this->migration();

        $migration->down();

        $this->assertSame($before, $this->snapshot());

        $migration->up();

        $this->assertSame($before, $this->snapshot());

        try {
            DB::table('iam_role_permission')->insert($mapping);

            $this->fail('Restored constraint did not reject duplicate.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'UNIQUE constraint failed',
                $exception->getMessage()
            );
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_legacy_duplicates_block_upgrade_without_data_loss(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $migration = $this->migration();

        $migration->down();

        $mapping = $this->mapping();

        try {
            DB::table('iam_role_permission')->insert([
                $mapping,
                $mapping,
            ]);

            $before = $this->snapshot();

            try {
                $migration->up();

                $this->fail('Migration accepted legacy duplicates.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString(
                    'Duplicate IAM role-permission mappings detected',
                    $exception->getMessage()
                );
            }

            $this->assertSame($before, $this->snapshot());
        } finally {
            // Remove only the synthetic test mappings.
            DB::table('iam_role_permission')
                ->where($mapping)
                ->delete();

            // Restore the schema expected by Testbench teardown.
            $migration->up();
        }
    }
}
