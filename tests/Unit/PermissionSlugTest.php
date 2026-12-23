<?php

namespace ApurbaLabs\IAM\Tests\Unit;

use ApurbaLabs\IAM\Services\RBAC\PermissionSlug;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PermissionSlugTest extends TestCase
{
    public static function validSlugs(): array
    {
        return [
            ['invoice.approve', 'invoice', 'approve'],
            ['approval.finance.approve', 'approval.finance', 'approve'],
            ['feedback.report.*', 'feedback.report', '*'],
            ['*.export', '*', 'export'],
            ['*.*', '*', '*'],
            ['product_category.read', 'product_category', 'read'],
            ['product-category.read', 'product-category', 'read'],
            ['catalog.v2.update', 'catalog.v2', 'update'],
        ];
    }

    #[DataProvider('validSlugs')]
    public function test_valid_slugs_are_split_consistently(
        string $slug,
        string $resource,
        string $action
    ): void {
        $this->assertTrue(PermissionSlug::valid($slug));
        $this->assertSame(
            [$resource, $action],
            PermissionSlug::split($slug)
        );
    }

    public static function invalidSlugs(): array
    {
        return [
            [null],
            [false],
            [123],
            [[]],
            [''],
            ['invoice'],
            ['exportReports'],
            ['invoice.'],
            ['.approve'],
            ['invoice..approve'],
            ['Invoice.Approve'],
            [' invoice.approve'],
            ["invoice.approve\n"],
            ['invoice*.approve'],
            ['feedback.*.export'],
            ['invoice.approve*'],
            ['invoice/approve'],
            [str_repeat('a', 254) . '.b'],
        ];
    }

    #[DataProvider('invalidSlugs')]
    public function test_invalid_slugs_are_rejected(mixed $slug): void
    {
        $this->assertFalse(PermissionSlug::valid($slug));
    }

    public function test_invalid_slug_cannot_be_split(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PermissionSlug::split('invoice..approve');
    }

    public function test_nested_resource_matching_is_exact(): void
    {
        $this->assertSame([
            'feedback.report.export',
            'feedback.report.*',
            'feedback.report.manage',
            '*.export',
            '*.*',
        ], PermissionSlug::matchingGrants('feedback.report.export'));
    }

    public function test_parent_resource_does_not_grant_nested_access(): void
    {
        $grants = PermissionSlug::matchingGrants(
            'feedback.report.export'
        );

        $this->assertNotContains('feedback.*', $grants);
        $this->assertNotContains('feedback.manage', $grants);
        $this->assertNotContains('feedback.submission.*', $grants);
    }

    public function test_invalid_and_wildcard_requests_have_no_matches(): void
    {
        foreach ([
            '',
            'exportReports',
            'invoice.*',
            '*.export',
            '*.*',
        ] as $permission) {
            $this->assertSame(
                [],
                PermissionSlug::matchingGrants($permission)
            );
        }
    }

    public function test_manage_matching_has_no_duplicate_grants(): void
    {
        $this->assertSame([
            'invoice.manage',
            'invoice.*',
            '*.manage',
            '*.*',
        ], PermissionSlug::matchingGrants('invoice.manage'));
    }

    public function test_maximum_slug_length_is_supported(): void
    {
        $this->assertTrue(
            PermissionSlug::valid(str_repeat('a', 253) . '.b')
        );
    }
}
