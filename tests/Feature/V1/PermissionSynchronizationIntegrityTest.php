<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Services\RBAC\ActionRegistry;
use ApurbaLabs\IAM\Services\RBAC\ResourceRegistry;
use ApurbaLabs\IAM\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class PermissionSynchronizationIntegrityTest extends TestCase
{
    public static function invalidRegistrations(): array
    {
        return [
            ['InvalidResource', 'export'],
            ['feedback..report', 'export'],
            ['feedback.*', 'export'],
            ['feedback.report', 'Finance'],
            ['feedback.report', 'finance.approve'],
            ['feedback.report', ''],
            ['feedback.report', 'export*'],
        ];
    }

    #[DataProvider('invalidRegistrations')]
    public function test_invalid_registry_prevents_all_writes(
        string $resource,
        string $action
    ): void {
        app(ResourceRegistry::class)->register('invoice');
        app(ResourceRegistry::class)->register($resource);
        app(ActionRegistry::class)->register([$action]);

        $before = Permission::orderBy('id')->get()->toArray();

        $this->artisan('iam:sync-permissions')
            ->assertExitCode(1);

        $this->assertSame(
            $before,
            Permission::orderBy('id')->get()->toArray()
        );

        $this->artisan('iam:sync-permissions', ['--dry-run' => true])
            ->assertExitCode(1);

        $this->assertSame(
            $before,
            Permission::orderBy('id')->get()->toArray()
        );
    }

    public function test_nested_resources_synchronize_correctly(): void
    {
        app(ResourceRegistry::class)->register('feedback.report');
        app(ActionRegistry::class)->register(['export']);

        $this->artisan('iam:sync-permissions')
            ->assertExitCode(0);

        $this->assertDatabaseHas('iam_permissions', [
            'slug' => 'feedback.report.export',
            'resource' => 'feedback.report',
            'action' => 'export',
        ]);

        $this->assertDatabaseHas('iam_permissions', [
            'slug' => 'feedback.report.*',
            'resource' => 'feedback.report',
            'action' => '*',
        ]);
    }

    public function test_persistence_failure_rolls_back_synchronization(): void
    {
        app(ResourceRegistry::class)->register('invoice');
        app(ActionRegistry::class)->register(['export']);

        Permission::create([
            'slug' => 'existing.read',
            'name' => 'Existing Permission',
        ]);

        $before = Permission::orderBy('id')->get()->toArray();
        $earlierInsertObserved = false;

        Permission::creating(
            function (Permission $permission) use (&$earlierInsertObserved): void {
                if ($permission->slug === 'invoice.export') {
                    $earlierInsertObserved = Permission::where(
                        'slug',
                        'invoice.create'
                    )->exists();

                    throw new RuntimeException(
                        'Simulated synchronization failure'
                    );
                }
            }
        );

        try {
            $this->artisan('iam:sync-permissions')->run();

            $this->fail('Expected synchronization failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Simulated synchronization failure',
                $exception->getMessage()
            );
        }

        $this->assertTrue($earlierInsertObserved);

        $this->assertSame(
            $before,
            Permission::orderBy('id')->get()->toArray()
        );
    }
}
