<?php

use Illuminate\Support\Facades\Route;

use ApurbaLabs\IAM\Http\Controllers\Api\CheckController;
use ApurbaLabs\IAM\Http\Controllers\Api\RoleController;
use ApurbaLabs\IAM\Http\Controllers\Api\PermissionController;
use ApurbaLabs\IAM\Http\Controllers\Api\ScopeController;

Route::prefix('api/iam')
    ->middleware(['api', 'auth:sanctum'])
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
    });