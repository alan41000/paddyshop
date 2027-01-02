<?php
declare(strict_types=1);

namespace app\Modules\Admin\Application;

use app\Modules\Admin\Domain\AdminPolicy;
use app\Modules\Admin\Domain\Repository\AdminRepository;
use app\Shared\Exception\BusinessException;

/** Public server-side authorization capability for future Backend modules. No permission cache. */
final class AdminAccessService
{
    public function __construct(private readonly AdminRepository $repository)
    {
    }

    public function snapshot(int $adminId): array
    {
        $admin = $this->repository->find('admin', $adminId);
        if ($admin === null || (int) $admin['status'] !== AdminPolicy::ACTIVE) {
            throw new BusinessException('ADMIN_SESSION_INVALID', 'Authentication required');
        }
        $roles = array_values(array_filter($this->repository->roles($adminId), static fn (array $role): bool => AdminPolicy::enabled($role['enabled'])));
        $super = AdminPolicy::super($roles);
        $all = AdminPolicy::effective($this->repository->all('permission'));
        $ids = [];
        foreach ($roles as $role) {
            foreach ($this->repository->permissions((int) $role['id']) as $permission) {
                $ids[] = (int) $permission['id'];
            }
        }
        $granted = array_values(array_filter($all, static fn (array $item): bool => $super || in_array((int) $item['id'], $ids, true)));
        $keys = array_values(array_unique(array_filter(array_column($granted, 'permission_key'))));
        sort($keys);
        return ['is_super_admin' => $super, 'roles' => $roles, 'permissions' => $keys, 'permission_ids' => array_map('intval', array_column($granted, 'id'))];
    }

    public function requirePermission(int $adminId, string $permission): void
    {
        // An empty route declaration is never a wildcard, including for the super administrator.
        if ($permission === '') {
            throw new BusinessException('ADMIN_FORBIDDEN', 'Permission denied');
        }
        $access = $this->snapshot($adminId);
        if (!$access['is_super_admin'] && !in_array($permission, $access['permissions'], true)) {
            throw new BusinessException('ADMIN_FORBIDDEN', 'Permission denied');
        }
    }

    public function requireSuper(int $adminId): void
    {
        if (!$this->snapshot($adminId)['is_super_admin']) {
            throw new BusinessException('ADMIN_FORBIDDEN', 'Permission denied');
        }
    }

    public function hasRole(int $adminId, string $code): bool
    {
        return in_array($code, array_column($this->snapshot($adminId)['roles'], 'code'), true);
    }

    public function menus(int $adminId): array
    {
        $access = $this->snapshot($adminId);
        return AdminPolicy::menuTree($this->repository->all('permission'), $access['permission_ids'], $access['is_super_admin']);
    }
}
