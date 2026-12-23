<?php

declare(strict_types=1);

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MigrationOwnershipTest extends TestCase
{
    public function test_user_role_rollback_preserves_application_users(): void
    {
        $this->assertSame(
            'testbench',
            config('database.default')
        );

        $this->assertSame(
            'sqlite',
            DB::connection()->getDriverName()
        );

        $this->assertSame(
            ':memory:',
            DB::connection()->getDatabaseName()
        );

        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('iam_user_role'));

        $userId = DB::table('users')->insertGetId([
            'name' => 'Migration Ownership Test',
            'email' => 'migration-ownership@example.test',
            'password' => bcrypt('test-password'),
        ]);

        $migration = require dirname(__DIR__, 3)
            . '/database/migrations/'
            . '2026_04_03_080642_create_iam_user_role_table.php';

        $globalConstraint = require dirname(__DIR__, 3)
            . '/database/migrations/'
            . '2026_12_23_220000_enforce_iam_global_assignment_uniqueness.php';

        // Roll back dependent schema changes first.
        $globalConstraint->down();

        $migration->down();

        try {
            $this->assertFalse(
                Schema::hasTable('iam_user_role'),
                'IAM must remove its own pivot table.'
            );

            $this->assertTrue(
                Schema::hasTable('users'),
                'IAM rollback must preserve the application users table.'
            );

            $this->assertTrue(
                DB::table('users')->where('id', $userId)->exists(),
                'IAM rollback must preserve existing application users.'
            );
        } finally {
            // Restore the schema expected by Testbench teardown.
            $migration->up();
            $globalConstraint->up();
        }

        $this->assertTrue(Schema::hasTable('iam_user_role'));

        $this->assertTrue(
            DB::table('users')->where('id', $userId)->exists()
        );
    }
}
