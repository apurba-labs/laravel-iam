<?php

namespace ApurbaLabs\IAM\Services\RBAC;

use InvalidArgumentException;

final class PermissionSlug
{
    private const PATTERN =
        '/\A(?:\*|[a-z0-9][a-z0-9_-]*(?:\.[a-z0-9][a-z0-9_-]*)*)\.(?:\*|[a-z0-9][a-z0-9_-]*)\z/';

    public static function valid(mixed $slug): bool
    {
        return is_string($slug)
            && strlen($slug) <= 255
            && preg_match(self::PATTERN, $slug) === 1;
    }

    /**
     * Split a canonical slug at its final dot.
     *
     * @return array{0: string, 1: string}
     */
    public static function split(string $slug): array
    {
        if (!self::valid($slug)) {
            throw new InvalidArgumentException(
                'Invalid permission slug.'
            );
        }

        $separator = strrpos($slug, '.');

        return [
            substr($slug, 0, $separator),
            substr($slug, $separator + 1),
        ];
    }

    /**
     * Return grants that cover a concrete permission.
     *
     * @return list<string>
     */
    public static function matchingGrants(string $permission): array
    {
        if (!self::valid($permission)) {
            return [];
        }

        [$resource, $action] = self::split($permission);

        // Wildcard grants are not concrete authorization requests.
        if ($resource === '*' || $action === '*') {
            return [];
        }

        return array_values(array_unique([
            $permission,
            "{$resource}.*",
            "{$resource}.manage",
            "*.{$action}",
            '*.*',
        ]));
    }
}
