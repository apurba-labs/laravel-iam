<?php

namespace ApurbaLabs\IAM\Services\RBAC;

final class AssignmentScope
{
    public static function valid(mixed $id): bool
    {
        if ($id === null) {
            return true;
        }

        if (is_int($id)) {
            return $id > 0;
        }

        if (!is_string($id)) {
            return false;
        }

        // Round-trip to reject signs, padding, scientific notation and overflow.
        $integer = (int) $id;

        return $integer > 0 && (string) $integer === $id;
    }

    public static function constrain($query, $id): void
    {
        if (!self::valid($id)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function ($pivot) use ($id) {
            $pivot->whereNull('iam_user_role.scope_id');
            if ($id !== null) {
                $pivot->orWhere('iam_user_role.scope_id', $id);
            }
        });
    }
}
