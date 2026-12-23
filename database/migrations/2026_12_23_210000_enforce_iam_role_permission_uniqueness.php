<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('iam_role_permission')
            ->select('role_id', 'permission_id')
            ->groupBy('role_id', 'permission_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicates) {
            throw new RuntimeException(
                'Duplicate IAM role-permission mappings detected. '
                . 'Review and resolve duplicates before migrating.'
            );
        }

        Schema::table('iam_role_permission', function (Blueprint $table) {
            $table->unique(
                ['role_id', 'permission_id'],
                'iam_role_permission_unique'
            );
        });
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            // InnoDB may remove the original implicit foreign-key
            // index when the composite unique index is introduced.
            // Restore independent support before removing uniqueness.
            $hasSupportingIndex = false;

            foreach (Schema::getIndexes('iam_role_permission') as $index) {
                if (
                    $index['name'] !== 'iam_role_permission_unique'
                    && ($index['columns'][0] ?? null) === 'role_id'
                ) {
                    $hasSupportingIndex = true;
                    break;
                }
            }

            if (!$hasSupportingIndex) {
                Schema::table('iam_role_permission', function (Blueprint $table) {
                    $table->index(
                        'role_id',
                        'iam_role_permission_role_id_foreign'
                    );
                });
            }
        }

        Schema::table('iam_role_permission', function (Blueprint $table) {
            $table->dropUnique('iam_role_permission_unique');
        });
    }
};
