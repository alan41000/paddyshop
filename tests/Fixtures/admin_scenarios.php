<?php
declare(strict_types=1);

use app\Modules\Admin\Application\AdminAccessService;
use app\Modules\Admin\Application\AdminAuthService;
use app\Modules\Admin\Application\AdminManagementService;
use app\Modules\Admin\Application\Contract\LoginRateLimiter;
use app\Modules\Admin\Domain\Repository\AdminRepository;
use app\Shared\Exception\BusinessException;

function adminRejected(callable $action, string $code): void
{
    try {
        $action();
    } catch (BusinessException $error) {
        check($error->errorCode() === $code, 'Expected rejection: ' . $code . ', received ' . $error->errorCode());
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $code);
}

/** Shared scenario suite: run against fake or isolated real MySQL/PostgreSQL tables. */
function adminScenarios(AdminRepository $repository): array
{
    $limiter = new class implements LoginRateLimiter {
        public function assertAllowed(string $username, string $ipAddress, int $now): void {}
        public function recordFailure(string $username, string $ipAddress, int $now): void {}
        public function clear(string $username, string $ipAddress): void {}
    };
    $access = new AdminAccessService($repository);
    $auth = new AdminAuthService($repository, $access, $limiter);
    $management = new AdminManagementService($repository, $access);
    $password = bin2hex(random_bytes(16));
    $root = $management->bootstrap('initial_admin', $password);
    adminRejected(fn () => $management->bootstrap('another_admin', $password), 'ADMIN_ALREADY_INITIALIZED');
    $login = $auth->login('initial_admin', $password, '127.0.0.1', ['device_id' => 'test-one']);
    check(!isset($login['admin']['password_hash']), 'Account hash never returned');
    $identity = $auth->authenticate($login['token']);
    $session = $repository->find('session', $identity['session_id']);
    check($session['token_hash'] === hash('sha256', $login['token']) && strlen($login['token']) === 43, 'Opaque token hash storage');
    adminRejected(fn () => $auth->login('initial_admin', 'invalid-password', '127.0.0.1', []), 'ADMIN_INVALID_CREDENTIALS');
    adminRejected(fn () => $auth->login('missing_admin', $password, '127.0.0.1', []), 'ADMIN_INVALID_CREDENTIALS');
    adminRejected(fn () => $auth->authenticate('invalid'), 'ADMIN_SESSION_INVALID');
    $rotated = $auth->refresh($login['token'], '127.0.0.1', []);
    adminRejected(fn () => $auth->authenticate($login['token']), 'ADMIN_SESSION_INVALID');
    adminRejected(fn () => $auth->refresh($login['token'], '127.0.0.1', []), 'ADMIN_SESSION_INVALID');
    check((int) $repository->find('session', $identity['session_id'])['replaced_by_session_id'] === $rotated['session_id'], 'Rotation links old and new sessions');
    $repository->update('session', $rotated['session_id'], ['expires_time' => time() - 1]);
    adminRejected(fn () => $auth->authenticate($rotated['token']), 'ADMIN_SESSION_INVALID');
    $one = $auth->login('initial_admin', $password, '127.0.0.1', ['device_id' => 'test-one']);
    $two = $auth->login('initial_admin', $password, '127.0.0.1', ['device_id' => 'test-two']);
    $auth->logout($auth->authenticate($one['token']));
    adminRejected(fn () => $auth->authenticate($one['token']), 'ADMIN_SESSION_INVALID');
    $auth->authenticate($two['token']);
    $auth->logout($auth->authenticate($two['token']), true);
    adminRejected(fn () => $auth->authenticate($two['token']), 'ADMIN_SESSION_INVALID');

    $worker = $management->saveAdmin($root, null, ['username' => 'worker_admin', 'password' => $password]);
    $workerId = (int) $worker['id'];
    check($access->snapshot($workerId)['permissions'] === [], 'No role means no permissions');
    adminRejected(fn () => $access->requirePermission($workerId, 'admin.view'), 'ADMIN_FORBIDDEN');
    $a = $management->saveRole($root, null, ['code' => 'account_reader', 'name' => 'Account reader']);
    $b = $management->saveRole($root, null, ['code' => 'role_reader', 'name' => 'Role reader']);
    $view = $repository->findBy('permission', 'permission_key', 'admin.view');
    $roleView = $repository->findBy('permission', 'permission_key', 'role.view');
    $management->assignPermissions($root, (int) $a['id'], [(int) $view['id']]);
    $management->assignPermissions($root, (int) $b['id'], [(int) $view['id'], (int) $roleView['id']]);
    $management->assignRoles($root, $workerId, [(int) $a['id']]);
    $access->requirePermission($workerId, 'admin.view');
    check(count($access->snapshot($workerId)['permissions']) === 1, 'Single role');
    $management->assignRoles($root, $workerId, [(int) $a['id'], (int) $b['id']]);
    check(count($access->snapshot($workerId)['permissions']) === 2, 'Multiple role union without duplicates');
    $management->saveRole($root, (int) $b['id'], ['enabled' => false]);
    adminRejected(fn () => $access->requirePermission($workerId, 'role.view'), 'ADMIN_FORBIDDEN');
    $management->assignPermissions($root, (int) $a['id'], []);
    adminRejected(fn () => $access->requirePermission($workerId, 'admin.view'), 'ADMIN_FORBIDDEN');
    $management->saveRole($root, (int) $b['id'], ['enabled' => true]);
    $delegated = [];
    foreach (['admin.update', 'admin.password', 'admin.roles', 'role.permissions', 'permission.update'] as $key) {
        $delegated[] = (int) $repository->findBy('permission', 'permission_key', $key)['id'];
    }
    $management->assignPermissions($root, (int) $b['id'], $delegated);
    adminRejected(fn () => $management->removeRole($root, (int) $a['id']), 'ADMIN_ROLE_IN_USE');
    adminRejected(fn () => $management->assignRoles($workerId, $workerId, []), 'ADMIN_FORBIDDEN');
    adminRejected(fn () => $management->assignPermissions($workerId, (int) $a['id'], [(int) $view['id']]), 'ADMIN_FORBIDDEN');
    adminRejected(fn () => $management->saveRole($workerId, (int) $a['id'], ['enabled' => true]), 'ADMIN_FORBIDDEN');
    adminRejected(fn () => $management->saveAdmin($workerId, $root, ['display_name' => 'Attempt']), 'ADMIN_FORBIDDEN');
    adminRejected(fn () => $management->saveAdmin($workerId, $workerId, ['display_name' => 'Attempt']), 'ADMIN_FORBIDDEN');
    adminRejected(fn () => $management->resetPassword($workerId, $root, $password), 'ADMIN_FORBIDDEN');
    adminRejected(fn () => $management->savePermission($workerId, (int) $view['id'], ['permission_type' => 1]), 'ADMIN_FORBIDDEN');
    adminRejected(fn () => $access->requirePermission($root, ''), 'ADMIN_FORBIDDEN');
    $access->requirePermission($root, 'future.module');
    check($access->hasRole($root, 'super_admin'), 'Server-side super role');
    $rootRole = $repository->findBy('role', 'code', 'super_admin');
    adminRejected(fn () => $management->removeRole($root, (int) $rootRole['id']), 'ADMIN_PROTECTED_RESOURCE');
    adminRejected(fn () => $management->saveRole($root, (int) $rootRole['id'], ['enabled' => false]), 'ADMIN_PROTECTED_RESOURCE');
    adminRejected(fn () => $management->removeAdmin($root, $root), 'ADMIN_FORBIDDEN');
    adminRejected(fn () => $management->assignRoles($root, $root, []), 'ADMIN_FORBIDDEN');
    adminRejected(fn () => $management->removePermission($root, (int) $view['id']), 'ADMIN_PROTECTED_RESOURCE');
    $secondRoot = $management->saveAdmin($root, null, ['username' => 'second_root', 'password' => $password]);
    $management->assignRoles($root, (int) $secondRoot['id'], [(int) $rootRole['id']]);
    check($access->snapshot((int) $secondRoot['id'])['is_super_admin'], 'Super status comes from server role associations');
    $secondLogin = $auth->login('second_root', $password, '127.0.0.1', []);
    $management->setAdminStatus($root, (int) $secondRoot['id'], 2);
    adminRejected(fn () => $auth->authenticate($secondLogin['token']), 'ADMIN_SESSION_INVALID');
    adminRejected(fn () => $management->setAdminStatus($root, $root, 2), 'ADMIN_FORBIDDEN');

    $directory = $management->savePermission($root, null, ['name' => 'Catalog', 'permission_type' => 0]);
    $menu = $management->savePermission($root, null, ['name' => 'Catalog page', 'permission_type' => 1, 'parent_id' => (int) $directory['id'], 'permission_key' => 'catalog.view', 'route_path' => '/catalog']);
    $menuId = (int) $menu['id'];
    $management->assignPermissions($root, (int) $a['id'], [$menuId]);
    $tree = $access->menus($workerId);
    check(count($tree) === 1 && (int) $tree[0]['children'][0]['id'] === $menuId && $tree[0]['route_path'] === null, 'Authorized menu and structural ancestor');
    $management->savePermission($root, $menuId, ['enabled' => false]);
    adminRejected(fn () => $access->requirePermission($workerId, 'catalog.view'), 'ADMIN_FORBIDDEN');
    check($access->menus($workerId) === [], 'Disabled menu not returned');
    $management->savePermission($root, $menuId, ['enabled' => true]);
    $management->savePermission($root, (int) $directory['id'], ['enabled' => false]);
    check($management->permissionTree($root) !== [], 'Permission editor tree includes disabled nodes');
    adminRejected(fn () => $access->requirePermission($workerId, 'catalog.view'), 'ADMIN_FORBIDDEN');
    adminRejected(fn () => $management->savePermission($root, (int) $directory['id'], ['parent_id' => $menuId]), 'ADMIN_INPUT_INVALID');
    adminRejected(fn () => $management->removePermission($root, (int) $directory['id']), 'ADMIN_RESOURCE_IN_USE');
    $before = $management->adminRoles($root, $workerId);
    adminRejected(fn () => $management->assignRoles($root, $workerId, [(int) $a['id'], PHP_INT_MAX]), 'ADMIN_NOT_FOUND');
    check($management->adminRoles($root, $workerId) === $before, 'Invalid batch leaves previous roles intact');
    $beforePermissions = $management->rolePermissions($root, (int) $a['id']);
    adminRejected(fn () => $management->assignPermissions($root, (int) $a['id'], [$menuId, PHP_INT_MAX]), 'ADMIN_NOT_FOUND');
    check($management->rolePermissions($root, (int) $a['id']) === $beforePermissions, 'Invalid permission batch is atomic');
    $management->removePermission($root, $menuId);
    check($repository->permissions((int) $a['id']) === [], 'Permission deletion cleans links');
    $management->assignRoles($root, $workerId, []);
    $management->removeRole($root, (int) $a['id']);
    check($repository->find('role', (int) $a['id']) === null, 'Unused role deletion');
    $workerLogin = $auth->login('worker_admin', $password, '127.0.0.1', []);
    $management->setAdminStatus($root, $workerId, 2);
    adminRejected(fn () => $auth->authenticate($workerLogin['token']), 'ADMIN_SESSION_INVALID');
    adminRejected(fn () => $auth->login('worker_admin', $password, '127.0.0.1', []), 'ADMIN_INVALID_CREDENTIALS');
    $management->setAdminStatus($root, $workerId, 1);
    $management->saveAdmin($root, $workerId, ['display_name' => 'Updated worker']);
    $workerLogin = $auth->login('worker_admin', $password, '127.0.0.1', []);
    $newPassword = bin2hex(random_bytes(16));
    $auth->changeOwnPassword($workerId, $password, $newPassword, $newPassword);
    adminRejected(fn () => $auth->authenticate($workerLogin['token']), 'ADMIN_SESSION_INVALID');
    adminRejected(fn () => $auth->login('worker_admin', $password, '127.0.0.1', []), 'ADMIN_INVALID_CREDENTIALS');
    $workerLogin = $auth->login('worker_admin', $newPassword, '127.0.0.1', []);
    $auth->revokeSession($workerId, $workerLogin['session_id']);
    adminRejected(fn () => $auth->authenticate($workerLogin['token']), 'ADMIN_SESSION_INVALID');
    adminRejected(fn () => $auth->revokeSession($workerId, $login['session_id']), 'ADMIN_NOT_FOUND');
    $management->resetPassword($root, $workerId, $password);
    $management->removeAdmin($root, $workerId);
    check($repository->find('admin', $workerId) === null && $repository->roles($workerId) === [] && $repository->sessions($workerId, time()) === [], 'Account deletion cleans roles and sessions');
    return [$auth, $management, $access, $root, $password];
}
