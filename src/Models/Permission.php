<?php

namespace ApurbaLabs\IAM\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use ApurbaLabs\IAM\Database\Factories\PermissionFactory;
use ApurbaLabs\IAM\Exceptions\InvalidPermissionException;
use Illuminate\Support\Str;
use ApurbaLabs\IAM\Services\RBAC\PermissionSlug;

class Permission extends Model
{
    use HasFactory;
    protected $fillable = ['slug', 'name', 'resource', 'action', 'description'];

    protected $table = 'iam_permissions';

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'iam_role_permission');
    }

    protected static function newFactory()
    {
        return PermissionFactory::new();
    }

    protected static function booted(): void
    {
        static::saving(function (Permission $permission): void {
            if ($permission->slug === null || $permission->slug === '') {
                throw InvalidPermissionException::slugRequired();
            }

            if (!PermissionSlug::valid($permission->slug)) {
                throw new InvalidPermissionException(
                    'Invalid canonical permission slug.'
                );
            }

            [$resource, $action] = PermissionSlug::split(
                $permission->slug
            );

            $permission->resource = $resource;
            $permission->action = $action;

            if (empty($permission->name)) {
                $permission->name = Str::headline(
                    str_replace('.', ' ', $permission->slug)
                );
            }
        });
    }
}
