<?php
declare(strict_types=1);

namespace app\Modules\Admin\Application;

use app\Modules\Admin\Domain\AdminPolicy;
use app\Modules\Admin\Domain\Repository\AdminRepository;
use app\Shared\Exception\BusinessException;

final class AdminManagementService
{
    public const PERMISSIONS = [
        'admin.view', 'admin.create', 'admin.update', 'admin.delete', 'admin.password', 'admin.status', 'admin.roles',
        'role.view', 'role.create', 'role.update', 'role.delete', 'role.status', 'role.permissions',
        'permission.view', 'permission.create', 'permission.update', 'permission.delete', 'permission.status',
    ];

    public function __construct(private readonly AdminRepository $repository, private readonly AdminAccessService $access)
    {
    }

    public function listing(int $actor, string $resource, int $page, int $perPage, array $filters = []): array
    {
        $this->access->requirePermission($actor, $resource . '.view');
        return $this->repository->page($resource, $page, $perPage, $filters);
    }

    public function detail(int $actor, string $resource, int $id): array
    {
        $this->access->requirePermission($actor, $resource . '.view');
        $row = $this->required($resource, $id);
        return $resource === 'admin' ? AdminPolicy::publicAdmin($row) : $row;
    }

    public function saveAdmin(int $actor, ?int $id, array $data): array
    {
        return $this->mutate(function () use ($actor, $id, $data): array {
            $this->access->requirePermission($actor, $id === null ? 'admin.create' : 'admin.update');
            $changes = array_intersect_key($data, array_flip(['username', 'display_name', 'email', 'status']));
            if (array_key_exists('status', $changes)) {
                $this->access->requirePermission($actor, 'admin.status');
            }
            if ($id !== null) {
                $this->guardTarget($actor, $id);
            }
            $this->unique('admin', 'username', $changes['username'] ?? null, $id);
            $this->unique('admin', 'email', $changes['email'] ?? null, $id);
            if ($id === null) {
                $changes['password_hash'] = AdminPolicy::password($data['password'] ?? '');
                $changes['status'] ??= AdminPolicy::ACTIVE;
                $id = $this->repository->create('admin', $changes);
            } else {
                if (isset($changes['status']) && (int) $changes['status'] !== AdminPolicy::ACTIVE) {
                    $this->protectLastSuper($id);
                }
                $this->repository->update('admin', $id, $changes);
                $this->repository->revokeSessions($id, time(), 'account_changed');
            }
            return AdminPolicy::publicAdmin($this->required('admin', $id));
        });
    }

    public function setAdminStatus(int $actor, int $id, int $status): void
    {
        $this->mutate(function () use ($actor, $id, $status): void {
            $this->access->requirePermission($actor, 'admin.status');
            $this->guardTarget($actor, $id);
            if ($status !== AdminPolicy::ACTIVE) {
                $this->protectLastSuper($id);
            }
            $this->repository->update('admin', $id, ['status' => $status]);
            $this->repository->revokeSessions($id, time(), 'status_changed');
        });
    }

    public function resetPassword(int $actor, int $id, string $password): void
    {
        $hash = AdminPolicy::password($password);
        $this->mutate(function () use ($actor, $id, $hash): void {
            $this->access->requirePermission($actor, 'admin.password');
            $this->guardTarget($actor, $id);
            $this->repository->update('admin', $id, ['password_hash' => $hash]);
            $this->repository->revokeSessions($id, time(), 'password_reset');
        });
    }

    public function removeAdmin(int $actor, int $id): void
    {
        $this->mutate(function () use ($actor, $id): void {
            $this->access->requirePermission($actor, 'admin.delete');
            $this->guardTarget($actor, $id);
            $this->protectLastSuper($id);
            // Existing SQL cascades admin sessions and user-role links.
            $this->repository->delete('admin', $id);
        });
    }

    public function adminRoles(int $actor, int $id): array
    {
        $this->access->requirePermission($actor, 'admin.view');
        $this->required('admin', $id);
        return $this->repository->roles($id);
    }

    /** Full replacement is also the batch add/remove operation, in one transaction. */
    public function assignRoles(int $actor, int $id, array $roleIds): void
    {
        $this->mutate(function () use ($actor, $id, $roleIds): void {
            $this->access->requireSuper($actor);
            $this->guardTarget($actor, $id);
            foreach ($roleIds as $roleId) {
                $this->required('role', $roleId);
            }
            $root = $this->repository->findBy('role', 'code', AdminPolicy::SUPER_ROLE);
            if ($root !== null && !in_array((int) $root['id'], $roleIds, true)) {
                $this->protectLastSuper($id);
            }
            $this->repository->replaceRoles($id, $roleIds);
            $this->repository->revokeSessions($id, time(), 'roles_changed');
        });
    }

    public function saveRole(int $actor, ?int $id, array $data): array
    {
        return $this->mutate(function () use ($actor, $id, $data): array {
            $this->access->requireSuper($actor);
            $changes = array_intersect_key($data, array_flip(['code', 'name', 'description', 'enabled']));
            if (($changes['code'] ?? '') === AdminPolicy::SUPER_ROLE || ($id !== null && $this->required('role', $id)['code'] === AdminPolicy::SUPER_ROLE)) {
                $this->protectedResource();
            }
            $this->unique('role', 'code', $changes['code'] ?? null, $id);
            if ($id === null) {
                $id = $this->repository->create('role', $changes + ['enabled' => true]);
            } else {
                $this->repository->update('role', $id, $changes);
            }
            return $this->required('role', $id);
        });
    }

    public function removeRole(int $actor, int $id): void
    {
        $this->mutate(function () use ($actor, $id): void {
            $this->access->requireSuper($actor);
            if ($this->required('role', $id)['code'] === AdminPolicy::SUPER_ROLE) {
                $this->protectedResource();
            }
            if ($this->repository->roleUsers($id, 1, 1)['pagination']['total'] > 0) {
                throw new BusinessException('ADMIN_ROLE_IN_USE', 'Role is assigned to administrators');
            }
            $this->repository->replacePermissions($id, []);
            $this->repository->delete('role', $id);
        });
    }

    public function roleUsers(int $actor, int $id, int $page, int $perPage): array
    {
        $this->access->requirePermission($actor, 'role.view');
        $this->required('role', $id);
        return $this->repository->roleUsers($id, $page, $perPage);
    }

    public function rolePermissions(int $actor, int $id): array
    {
        $this->access->requirePermission($actor, 'role.view');
        $this->required('role', $id);
        return $this->repository->permissions($id);
    }

    public function assignPermissions(int $actor, int $id, array $permissionIds): void
    {
        $this->mutate(function () use ($actor, $id, $permissionIds): void {
            $this->access->requireSuper($actor);
            if ($this->required('role', $id)['code'] === AdminPolicy::SUPER_ROLE) {
                $this->protectedResource();
            }
            foreach ($permissionIds as $permissionId) {
                $this->required('permission', $permissionId);
            }
            $this->repository->replacePermissions($id, $permissionIds);
        });
    }

    public function savePermission(int $actor, ?int $id, array $data): array
    {
        return $this->mutate(function () use ($actor, $id, $data): array {
            $this->access->requireSuper($actor);
            $changes = array_intersect_key($data, array_flip([
                'parent_id', 'code', 'name', 'permission_key', 'route_path', 'component',
                'icon', 'permission_type', 'sort_order', 'enabled',
            ]));
            $old = $id === null ? [] : $this->required('permission', $id);
            $merged = array_merge(['parent_id' => null, 'permission_key' => null, 'permission_type' => 0], $old, $changes);
            if (in_array($old['permission_key'] ?? '', self::PERMISSIONS, true)) {
                if ($merged['permission_key'] !== $old['permission_key'] || !AdminPolicy::enabled($merged['enabled'])) {
                    $this->protectedResource();
                }
            }
            if ((int) $merged['permission_type'] !== AdminPolicy::DIRECTORY && empty($merged['permission_key'])) {
                throw new BusinessException('ADMIN_INPUT_INVALID', 'Menu and action permissions require a permission key');
            }
            $this->unique('permission', 'permission_key', $merged['permission_key'], $id);
            $parent = $merged['parent_id'];
            $seen = [];
            while ($parent !== null) {
                if ((int) $parent === $id || isset($seen[$parent])) {
                    throw new BusinessException('ADMIN_INPUT_INVALID', 'Permission hierarchy contains a cycle');
                }
                $seen[$parent] = true;
                $ancestor = $this->required('permission', (int) $parent);
                if ((int) $ancestor['permission_type'] === AdminPolicy::ACTION) {
                    throw new BusinessException('ADMIN_INPUT_INVALID', 'Action permissions cannot have children');
                }
                $parent = $ancestor['parent_id'];
            }
            if ($id !== null && (int) $merged['permission_type'] === AdminPolicy::ACTION) {
                foreach ($this->repository->all('permission') as $node) {
                    if ((int) ($node['parent_id'] ?? 0) === $id) {
                        throw new BusinessException('ADMIN_RESOURCE_IN_USE', 'Permission has children');
                    }
                }
            }
            if ($id === null) {
                $id = $this->repository->create('permission', $changes + ['enabled' => true, 'sort_order' => 0, 'permission_type' => 0]);
            } else {
                $this->repository->update('permission', $id, $changes);
            }
            return $this->required('permission', $id);
        });
    }

    public function removePermission(int $actor, int $id): void
    {
        $this->mutate(function () use ($actor, $id): void {
            $this->access->requireSuper($actor);
            if (in_array($this->required('permission', $id)['permission_key'], self::PERMISSIONS, true)) {
                $this->protectedResource();
            }
            foreach ($this->repository->all('permission') as $node) {
                if ((int) ($node['parent_id'] ?? 0) === $id) {
                    throw new BusinessException('ADMIN_RESOURCE_IN_USE', 'Permission has children');
                }
            }
            $this->repository->delete('permission', $id); // SQL cascades role-permission links
        });
    }

    public function permissionTree(int $actor): array
    {
        $this->access->requirePermission($actor, 'permission.view');
        return AdminPolicy::tree($this->repository->all('permission'));
    }

    /** Offline first installation only. The CLI supplies a hidden password; no defaults. */
    public function bootstrap(string $username, string $password): int
    {
        $hash = AdminPolicy::password($password);
        return $this->mutate(function () use ($username, $hash): int {
            if ($this->repository->page('admin', 1, 1)['pagination']['total'] !== 0 || $this->repository->findBy('role', 'code', AdminPolicy::SUPER_ROLE) !== null) {
                throw new BusinessException('ADMIN_ALREADY_INITIALIZED', 'Admin initialization is only allowed on an empty installation');
            }
            $root = $this->repository->create('role', ['code' => AdminPolicy::SUPER_ROLE, 'name' => 'Super administrator', 'enabled' => true]);
            foreach (self::PERMISSIONS as $key) {
                if ($this->repository->findBy('permission', 'permission_key', $key) === null) {
                    $this->repository->create('permission', ['name' => $key, 'permission_key' => $key, 'permission_type' => AdminPolicy::ACTION, 'enabled' => true, 'sort_order' => 0]);
                }
            }
            $id = $this->repository->create('admin', ['username' => $username, 'password_hash' => $hash, 'status' => AdminPolicy::ACTIVE]);
            $this->repository->replaceRoles($id, [$root]);
            return $id;
        });
    }

    private function mutate(callable $operation): mixed
    {
        return $this->repository->transaction(function () use ($operation): mixed {
            // All role/permission/account security writes share this lock order.
            $this->repository->lockSecurity();
            return $operation();
        });
    }

    private function required(string $resource, int $id): array
    {
        return $this->repository->find($resource, $id) ?? throw new BusinessException('ADMIN_NOT_FOUND', 'Resource not found');
    }

    private function guardTarget(int $actor, int $target): void
    {
        $this->required('admin', $target);
        if ($actor === $target) {
            throw new BusinessException('ADMIN_FORBIDDEN', 'Use the authenticated self-service endpoints');
        }
        // Account lock also serializes login, refresh, password and status changes.
        $this->repository->find('admin', $target, true);
        if (AdminPolicy::super($this->repository->roles($target))) {
            $this->access->requireSuper($actor);
        }
    }

    private function protectLastSuper(int $target): void
    {
        if (!AdminPolicy::super($this->repository->roles($target))) {
            return;
        }
        foreach ($this->repository->all('admin') as $admin) {
            if ((int) $admin['id'] !== $target && (int) $admin['status'] === AdminPolicy::ACTIVE && AdminPolicy::super($this->repository->roles((int) $admin['id']))) {
                return;
            }
        }
        $this->protectedResource();
    }

    private function unique(string $resource, string $field, ?string $value, ?int $id): void
    {
        if ($value === null) {
            return;
        }
        $existing = $this->repository->findBy($resource, $field, $value);
        if ($existing !== null && (int) $existing['id'] !== $id) {
            throw new BusinessException('ADMIN_CONFLICT', 'Unique value is unavailable');
        }
    }

    private function protectedResource(): never
    {
        throw new BusinessException('ADMIN_PROTECTED_RESOURCE', 'System resource or last active super administrator is protected');
    }
}
