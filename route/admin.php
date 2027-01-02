<?php
declare(strict_types=1);

use app\Modules\Admin\Presentation\Http\Controller\AdminController;
use app\Modules\Admin\Presentation\Http\Controller\AccessController;
use app\Modules\Admin\Presentation\Http\Middleware\AdminRouteGuard;
use think\facade\Route;

// New protected endpoints belong inside this group and must declare admin_access.
Route::group('admin/v1', function (): void {
    $admin = '\\' . AdminController::class;
    $access = '\\' . AccessController::class;
    $routes = [
        ['POST', 'auth/login', $admin . '@login', 'public'],
        ['POST', 'auth/refresh', $admin . '@refresh', 'self'],
        ['POST', 'auth/logout', $admin . '@logout', 'self'],
        ['POST', 'auth/logout-all', $admin . '@logoutAll', 'self'],
        ['GET', 'auth/me', $admin . '@me', 'self'],
        ['PUT', 'auth/password', $admin . '@password', 'self'],
        ['GET', 'auth/sessions', $admin . '@sessions', 'self'],
        ['DELETE', 'auth/sessions/:id', $admin . '@revokeSession', 'self'],
        ['GET', 'auth/menus', $access . '@menus', 'self'],
        ['GET', 'permissions/tree', $access . '@tree', 'permission.view', 'permission'],
        ['GET', 'admins', $admin . '@listing', 'admin.view'],
        ['GET', 'admins/:id', $admin . '@detail', 'admin.view'],
        ['POST', 'admins', $admin . '@create', 'admin.create'],
        ['PUT', 'admins/:id', $admin . '@update', 'admin.update'],
        ['DELETE', 'admins/:id', $admin . '@remove', 'admin.delete'],
        ['PUT', 'admins/:id/password', $admin . '@resetPassword', 'admin.password'],
        ['PUT', 'admins/:id/status', $admin . '@status', 'admin.status'],
        ['GET', 'admins/:id/roles', $admin . '@roles', 'admin.view'],
        ['PUT', 'admins/:id/roles', $admin . '@assignRoles', 'admin.roles'],
        ['GET', 'roles/:id/admins', $access . '@users', 'role.view', 'role'],
        ['GET', 'roles/:id/permissions', $access . '@permissions', 'role.view', 'role'],
        ['PUT', 'roles/:id/permissions', $access . '@assignPermissions', 'role.permissions', 'role'],
    ];
    foreach (['role' => 'roles', 'permission' => 'permissions'] as $resource => $path) {
        foreach ([['GET', '', 'listing', 'view'], ['GET', '/:id', 'detail', 'view'],
            ['POST', '', 'create', 'create'], ['PUT', '/:id', 'update', 'update'],
            ['DELETE', '/:id', 'remove', 'delete'], ['PUT', '/:id/status', 'status', 'status']] as $definition) {
            [$method, $suffix, $action, $permission] = $definition;
            $routes[] = [$method, $path . $suffix, $access . '@' . $action, $resource . '.' . $permission, $resource];
        }
    }
    foreach ($routes as $definition) {
        [$method, $path, $action, $permission] = $definition;
        Route::rule($path, $action, $method)->completeMatch()
            ->pattern(['id' => '[1-9][0-9]*'])
            ->option(['admin_access' => $permission, 'admin_resource' => $definition[4] ?? null]);
    }
    Route::miss(function (): never {
        throw new \think\exception\HttpException(404, 'Resource not found');
    })->option(['admin_access' => 'self']);
})->middleware(AdminRouteGuard::class);
