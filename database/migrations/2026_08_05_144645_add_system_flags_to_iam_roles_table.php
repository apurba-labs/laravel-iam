<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('iam_roles', function (Blueprint $table) {
            $table->boolean('is_system')
                ->default(false)
                ->after('description');

            $table->boolean('is_hidden')
                ->default(false)
                ->after('is_system');

            $table->boolean('has_full_access')
                ->default(false)
                ->after('is_hidden');

            $table->index('is_system');
            $table->index('is_hidden');
            $table->index('has_full_access');
        });
    }

    public function down(): void
    {
        Schema::table('iam_roles', function (Blueprint $table) {
            $table->dropIndex(['is_system']);
            $table->dropIndex(['is_hidden']);
            $table->dropIndex(['has_full_access']);

            $table->dropColumn([
                'is_system',
                'is_hidden',
                'has_full_access',
            ]);
        });
    }
};