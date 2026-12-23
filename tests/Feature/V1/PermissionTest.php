<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Exceptions\InvalidPermissionException;
use ApurbaLabs\IAM\Models\Permission;
use ApurbaLabs\IAM\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class PermissionTest extends TestCase
{
    use RefreshDatabase;

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_throws_exception_if_slug_is_missing()
    {
        $this->expectException(InvalidPermissionException::class);
        $this->expectExceptionMessage("A unique 'slug' is required");
        Permission::create(['name' => 'Just a Name']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_throws_exception_with_correct_message_if_slug_is_missing()
    {
        $this->expectException(InvalidPermissionException::class);

        $this->expectExceptionMessage("A unique 'slug' is required to create a Permission");

        Permission::create(['name' => 'Just a Name']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_works_fine_when_slug_is_provided()
    {
        $permission = Permission::create([
            'slug' => 'invoice.edit',
            'name' => 'Edit Invoice'
        ]);

        $this->assertEquals('invoice.edit', $permission->slug);
        $this->assertEquals('invoice', $permission->resource);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_reports_the_missing_slug_with_an_example(): void
    {
        $this->expectException(InvalidPermissionException::class);
        $this->expectExceptionMessage("A unique 'slug' is required to create a Permission (e.g., 'invoice.view').");

        Permission::create(['name' => 'Just a Name']);
    }
}
