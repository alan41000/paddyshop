<?php
declare(strict_types=1);

namespace app\Modules\Admin\Infrastructure\Persistence;

use app\Modules\Admin\Domain\Repository\AdminRepository;
use app\Modules\Admin\Infrastructure\Persistence\Model\AdminUserModel;
use app\Modules\Admin\Infrastructure\Persistence\Model\AdminRoleModel;
use app\Modules\Admin\Infrastructure\Persistence\Model\AdminPermissionModel;
use app\Modules\Admin\Infrastructure\Persistence\Model\AdminSessionModel;
use app\Modules\Admin\Infrastructure\Persistence\Model\AdminUserRoleModel;
use app\Modules\Admin\Infrastructure\Persistence\Model\AdminRolePermissionModel;
use think\facade\Db;

final class ThinkPhpAdminRepository implements AdminRepository
{
    private function model(string $resource): string
    {
        return match ($resource) {
            'admin' => AdminUserModel::class, 'role' => AdminRoleModel::class,
            'permission' => AdminPermissionModel::class, 'session' => AdminSessionModel::class,
            default => throw new \InvalidArgumentException('Unknown Admin resource'),
        };
    }

    public function transaction(callable $operation): mixed
    {
        return Db::transaction($operation);
    }

    public function lockSecurity(): void
    {
        AdminRoleModel::order('id')->lock(true)->select();
    }

    public function find(string $resource, int $id, bool $lock = false): ?array
    {
        $row = $this->model($resource)::where('id', $id)->lock($lock)->find();
        return $row === null || $row->isEmpty() ? null : $row->toArray();
    }

    public function findBy(string $resource, string $field, string $value): ?array
    {
        $allowed = ['admin' => ['username', 'email'], 'role' => ['code'], 'permission' => ['permission_key'], 'session' => ['token_hash']];
        if (!in_array($field, $allowed[$resource] ?? [], true)) {
            throw new \InvalidArgumentException('Unknown lookup field');
        }
        $row = $this->model($resource)::where($field, $value)->find();
        return $row === null || $row->isEmpty() ? null : $row->toArray();
    }

    public function page(string $resource, int $page, int $perPage, array $filters = []): array
    {
        $query = $this->model($resource)::where([]);
        $allowed = match ($resource) {
            'admin' => ['username', 'status'], 'role' => ['code', 'enabled'],
            'permission' => ['permission_type', 'enabled'], default => [],
        };
        foreach (array_intersect_key($filters, array_flip($allowed)) as $key => $value) {
            $query->where($key, $value);
        }
        $total = (clone $query)->count();
        $items = $query->order('id')->page($page, $perPage)->select()->toArray();
        if ($resource === 'admin') {
            $items = array_map(static fn (array $item): array => \app\Modules\Admin\Domain\AdminPolicy::publicAdmin($item), $items);
        }
        return ['items' => $items, 'pagination' => ['total' => $total, 'page' => $page, 'per_page' => $perPage]];
    }

    public function all(string $resource): array
    {
        return $this->model($resource)::order('id')->select()->toArray();
    }

    public function create(string $resource, array $data): int
    {
        return (int) $this->model($resource)::create($data)->getData('id');
    }

    public function update(string $resource, int $id, array $data): void
    {
        if (in_array($resource, ['admin', 'role', 'session'], true)) {
            $data['updated_time'] = time();
        }
        $this->model($resource)::where('id', $id)->update($data);
    }

    public function delete(string $resource, int $id): void
    {
        $this->model($resource)::where('id', $id)->delete();
    }

    public function roles(int $adminId): array
    {
        $ids = AdminUserRoleModel::where('admin_user_id', $adminId)->column('admin_role_id');
        return $ids === [] ? [] : AdminRoleModel::whereIn('id', $ids)->order('id')->select()->toArray();
    }

    public function permissions(int $roleId): array
    {
        $ids = AdminRolePermissionModel::where('admin_role_id', $roleId)->column('admin_permission_id');
        return $ids === [] ? [] : AdminPermissionModel::whereIn('id', $ids)->order('id')->select()->toArray();
    }

    public function roleUsers(int $roleId, int $page, int $perPage): array
    {
        $query = AdminUserModel::whereIn('id', AdminUserRoleModel::where('admin_role_id', $roleId)->field('admin_user_id')->buildSql());
        $total = (clone $query)->count();
        $items = $query->order('id')->page($page, $perPage)->select()->toArray();
        return ['items' => array_map(static fn (array $item): array => \app\Modules\Admin\Domain\AdminPolicy::publicAdmin($item), $items), 'pagination' => ['total' => $total, 'page' => $page, 'per_page' => $perPage]];
    }

    public function replaceRoles(int $adminId, array $roleIds): void
    {
        AdminUserRoleModel::where('admin_user_id', $adminId)->delete();
        foreach ($roleIds as $id) {
            AdminUserRoleModel::create(['admin_user_id' => $adminId, 'admin_role_id' => $id]);
        }
    }

    public function replacePermissions(int $roleId, array $permissionIds): void
    {
        AdminRolePermissionModel::where('admin_role_id', $roleId)->delete();
        foreach ($permissionIds as $id) {
            AdminRolePermissionModel::create(['admin_role_id' => $roleId, 'admin_permission_id' => $id]);
        }
    }

    public function sessions(int $adminId, int $now): array
    {
        return AdminSessionModel::where('admin_user_id', $adminId)->whereNull('revoked_time')
            ->where('expires_time', '>', $now)->withoutField('token_hash')->order('id', 'desc')->select()->toArray();
    }

    public function revokeSessions(int $adminId, int $now, string $reason, ?int $sessionId = null): int
    {
        $query = AdminSessionModel::where('admin_user_id', $adminId)->whereNull('revoked_time')->where('expires_time', '>', $now);
        if ($sessionId !== null) {
            $query->where('id', $sessionId);
        }
        return $query->update(['revoked_time' => $now, 'revocation_reason' => $reason, 'updated_time' => $now]);
    }

    public function replaceSession(int $id, string $hash, int $now, int $replacementId): bool
    {
        return AdminSessionModel::where('id', $id)->where('token_hash', $hash)->whereNull('revoked_time')
            ->where('expires_time', '>', $now)->update([
                'revoked_time' => $now, 'revocation_reason' => 'rotated',
                'replaced_by_session_id' => $replacementId, 'updated_time' => $now,
            ]) === 1;
    }
}
