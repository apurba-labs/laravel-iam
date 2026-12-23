<?php

namespace ApurbaLabs\IAM\Tests\Feature\V1;

use ApurbaLabs\IAM\Tests\TestCase;

class ManagementDefaultTest extends TestCase
{
    public function test_routes_are_absent_by_default(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            $this->assertFalse(str_starts_with($route->uri(), 'api/iam/'));
        }
        $this->getJson('/api/iam/roles')->assertNotFound();
    }
}
