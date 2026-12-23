<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Facades\IAM;
use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Models\Role;
use ApurbaLabs\IAM\Tests\Support\Models\User;
use ApurbaLabs\IAM\Tests\TestCase;
use Illuminate\Database\QueryException;

class ScopedAssignmentRollbackTest extends TestCase
{
    public function test_failed_sync_restores_original_assignments(): void
    {
        $user = User::factory()->create();

        $manager = Role::create(['name' => 'Manager']);
        $viewer = Role::create(['name' => 'Viewer']);
        $editor = Role::create(['name' => 'Editor']);

        $manager->permissions()->attach(
            Permission::create(['slug' => 'feedback.report.export'])
        );

        $user->assignRole($manager, 101)
            ->assignRole($manager, 102);

        $connection = $user->getConnection();

        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());

        $snapshot = fn () => $connection
            ->table('iam_user_role')
            ->where('user_id', $user->id)
            ->orderBy('role_id')
            ->orderBy('scope_id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $before = $snapshot();

        $editorId = (int) $editor->id;
        $viewerId = (int) $viewer->id;
        $managerId = (int) $manager->id;

        $connection->unprepared("
            CREATE TEMP TRIGGER iam_test_assignment_failure
            BEFORE INSERT ON iam_user_role
            WHEN NEW.role_id = {$editorId}
            BEGIN
                SELECT CASE
                    WHEN EXISTS (
                        SELECT 1 FROM iam_user_role
                        WHERE user_id = NEW.user_id
                        AND role_id = {$managerId}
                        AND scope_id = NEW.scope_id
                    )
                    THEN RAISE(ABORT, 'Original assignment still exists')

                    WHEN NOT EXISTS (
                        SELECT 1 FROM iam_user_role
                        WHERE user_id = NEW.user_id
                        AND role_id = {$viewerId}
                        AND scope_id = NEW.scope_id
                    )
                    THEN RAISE(ABORT, 'Earlier insertion missing')

                    ELSE RAISE(ABORT, 'Simulated assignment failure')
                END;
            END
        ");

        try {
            try {
                $user->syncRoles([
                    $viewer->id,
                    $editor->id,
                ], 101);

                $this->fail('Expected assignment failure.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString(
                    'Simulated assignment failure',
                    $exception->getMessage()
                );
            }

            $this->assertSame($before, $snapshot());

            $this->assertTrue(
                IAM::can($user, 'feedback.report.export', 101)
            );

            $this->assertTrue(
                IAM::can($user, 'feedback.report.export', 102)
            );

            $this->assertFalse(
                IAM::can($user, 'feedback.report.export')
            );

            $this->assertFalse($user->hasRole('viewer', 101));
            $this->assertFalse($user->hasRole('editor', 101));
        } finally {
            $connection->unprepared(
                'DROP TRIGGER IF EXISTS iam_test_assignment_failure'
            );
        }

        // Confirm normal synchronization works after rollback.
        $user->syncRoles([$viewer->id], 101);

        $this->assertTrue($user->hasRole('viewer', 101));
        $this->assertFalse($user->hasRole('manager', 101));
        $this->assertTrue($user->hasRole('manager', 102));
    }
}
