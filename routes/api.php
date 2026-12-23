<?php

use ApurbaLabs\IAM\Http\Controllers\Api\CheckController;
use ApurbaLabs\IAM\Http\Controllers\Api\PermissionController;
use ApurbaLabs\IAM\Http\Controllers\Api\RoleController;
use ApurbaLabs\IAM\Http\Controllers\Api\ScopeController;
use ApurbaLabs\IAM\Http\Controllers\Api\UserRoleController;
use ApurbaLabs\IAM\Middleware\AuthorizeManagement;
use Illuminate\Support\Facades\Route;

Route::prefix('api/iam')
    ->name('iam.')
    ->middleware(['api', 'auth:sanctum', AuthorizeManagement::class])
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Authorization
        |--------------------------------------------------------------------------
        */

        Route::post('check', [CheckController::class, 'check']);

        /*
        |--------------------------------------------------------------------------
        | Roles
        |--------------------------------------------------------------------------
        */

        Route::apiResource('roles', RoleController::class);

        Route::get(
            'roles/{role}/permissions',
            [RoleController::class, 'permissions']
        );

        Route::post(
            'roles/{role}/permissions',
            [RoleController::class, 'syncPermissions']
        );

        /*
        |--------------------------------------------------------------------------
        | Permissions
        |--------------------------------------------------------------------------
        */

        Route::apiResource('permissions', PermissionController::class);

        /*
        |--------------------------------------------------------------------------
        | Scopes
        |--------------------------------------------------------------------------
        */

        Route::apiResource('scopes', ScopeController::class);

        
        /*
        |--------------------------------------------------------------------------
        | User Roles
        |--------------------------------------------------------------------------
        */

        Route::get(
            'users/{user}/roles',
            [UserRoleController::class, 'index']
        );

        Route::post(
            'users/{user}/roles',
            [UserRoleController::class, 'sync']
        );

        Route::delete(
            'users/{user}/roles/{role}',
            [UserRoleController::class, 'detach']
        );
    });