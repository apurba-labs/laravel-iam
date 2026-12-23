<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection($this->getConnection());
        $driver = $connection->getDriverName();

        $this->validateDriver($driver);

        $duplicates = $connection->table('iam_user_role')
            ->whereNull('scope_id')
            ->select('user_id', 'role_id')
            ->groupBy('user_id', 'role_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicates) {
            throw new RuntimeException(
                'Duplicate IAM global role assignments detected. '
                . 'Review and resolve duplicates before migrating.'
            );
        }

        $grammar = $connection->getQueryGrammar();
        $table = $grammar->wrapTable('iam_user_role');

        if (in_array($driver, ['sqlite', 'pgsql'], true)) {
            $connection->statement("
                CREATE UNIQUE INDEX iam_global_assignment_unique
                ON {$table} (user_id, role_id)
                WHERE scope_id IS NULL
            ");

            return;
        }

        $connection->statement("
            ALTER TABLE {$table}
            ADD COLUMN global_scope_guard TINYINT
                GENERATED ALWAYS AS (
                    CASE WHEN scope_id IS NULL THEN 1 ELSE NULL END
                ) STORED,
            ADD UNIQUE INDEX iam_global_assignment_unique (
                user_id,
                role_id,
                global_scope_guard
            )
        ");
    }

    public function down(): void
    {
        $connection = DB::connection($this->getConnection());
        $driver = $connection->getDriverName();

        $this->validateDriver($driver);

        $grammar = $connection->getQueryGrammar();
        $table = $grammar->wrapTable('iam_user_role');

        if (in_array($driver, ['sqlite', 'pgsql'], true)) {
            $connection->statement(
                'DROP INDEX iam_global_assignment_unique'
            );

            return;
        }

        $connection->statement("
            ALTER TABLE {$table}
            DROP INDEX iam_global_assignment_unique,
            DROP COLUMN global_scope_guard
        ");
    }

    private function validateDriver(string $driver): void
    {
        if (!in_array(
            $driver,
            ['sqlite', 'pgsql', 'mysql', 'mariadb'],
            true
        )) {
            throw new RuntimeException(
                "Unsupported IAM database driver: {$driver}"
            );
        }
    }
};
