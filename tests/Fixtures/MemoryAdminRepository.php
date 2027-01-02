<?php
declare(strict_types=1);

namespace tests\Fixtures;

use app\Modules\Admin\Domain\AdminPolicy;
use app\Modules\Admin\Domain\Repository\AdminRepository;

/** In-memory use-case double, not evidence of database locking/constraint behavior. */
final class MemoryAdminRepository implements AdminRepository
{
    public array $data = ['admin' => [], 'role' => [], 'permission' => [], 'session' => []];
    public array $userRoles = [];
    public array $rolePermissions = [];
    public bool $loseRefresh = false;

    public function transaction(callable $operation): mixed
    {
        $before = [$this->data, $this->userRoles, $this->rolePermissions];
        try {
            return $operation();
        } catch (\Throwable $error) {
            [$this->data, $this->userRoles, $this->rolePermissions] = $before;
            throw $error;
        }
    }

    public function lockSecurity(): void
    {
    }

    public function find(string $resource, int $id, bool $lock = false): ?array
    {
        return $this->data[$resource][$id] ?? null;
    }

    public function findBy(string $resource, string $field, string $value): ?array
    {
        foreach ($this->data[$resource] as $row) {
            if (($row[$field] ?? null) === $value) {
                return $row;
            }
        }
        return null;
    }

    public function page(string $resource, int $page, int $perPage, array $filters = []): array
    {
        $rows = array_values(array_filter($this->data[$resource], static function (array $row) use ($filters): bool {
            foreach ($filters as $key => $value) {
                if (($row[$key] ?? null) != $value) {
                    return false;
                }
            }
            return true;
        }));
        if ($resource === 'admin') {
            $rows = array_map(static fn (array $item): array => AdminPolicy::publicAdmin($item), $rows);
        }
        return ['items' => array_slice($rows, ($page - 1) * $perPage, $perPage), 'pagination' => ['total' => count($rows), 'page' => $page, 'per_page' => $perPage]];
    }

    public function all(string $resource): array
    {
        return array_values($this->data[$resource]);
    }

    public function create(string $resource, array $data): int
    {
        $id = count($this->data[$resource]) === 0 ? 1 : max(array_keys($this->data[$resource])) + 1;
        $this->data[$resource][$id] = $data + [
            'id' => $id, 'parent_id' => null, 'enabled' => true, 'permission_key' => null,
            'sort_order' => 0, 'permission_type' => 0, 'revoked_time' => null,
            'created_time' => time(), 'updated_time' => time(),
        ];
        return $id;
    }

    public function update(string $resource, int $id, array $data): void
    {
        $this->data[$resource][$id] = array_merge($this->data[$resource][$id], $data);
    }

    public function delete(string $resource, int $id): void
    {
        unset($this->data[$resource][$id]);
        if ($resource === 'admin') {
            unset($this->userRoles[$id]);
            foreach ($this->data['session'] as $sessionId => $session) {
                if ((int) $session['admin_user_id'] === $id) {
                    unset($this->data['session'][$sessionId]);
                }
            }
        }
        if ($resource === 'role') {
            unset($this->rolePermissions[$id]);
        }
        if ($resource === 'permission') {
            foreach ($this->rolePermissions as &$ids) {
                $ids = array_values(array_diff($ids, [$id]));
            }
        }
    }

    public function roles(int $adminId): array
    {
        return array_values(array_intersect_key($this->data['role'], array_flip($this->userRoles[$adminId] ?? [])));
    }

    public function permissions(int $roleId): array
    {
        return array_values(array_intersect_key($this->data['permission'], array_flip($this->rolePermissions[$roleId] ?? [])));
    }

    public function roleUsers(int $roleId, int $page, int $perPage): array
    {
        $rows = [];
        foreach ($this->userRoles as $id => $roles) {
            if (in_array($roleId, $roles, true)) {
                $rows[] = AdminPolicy::publicAdmin($this->data['admin'][$id]);
            }
        }
        return ['items' => array_slice($rows, ($page - 1) * $perPage, $perPage), 'pagination' => ['total' => count($rows), 'page' => $page, 'per_page' => $perPage]];
    }

    public function replaceRoles(int $adminId, array $roleIds): void
    {
        $this->userRoles[$adminId] = $roleIds;
    }

    public function replacePermissions(int $roleId, array $permissionIds): void
    {
        $this->rolePermissions[$roleId] = $permissionIds;
    }

    public function sessions(int $adminId, int $now): array
    {
        $rows = array_values(array_filter($this->data['session'], static fn (array $row): bool => (int) $row['admin_user_id'] === $adminId && $row['revoked_time'] === null && $row['expires_time'] > $now));
        foreach ($rows as &$row) {
            unset($row['token_hash']);
        }
        return $rows;
    }

    public function revokeSessions(int $adminId, int $now, string $reason, ?int $sessionId = null): int
    {
        $count = 0;
        foreach ($this->data['session'] as $id => $row) {
            if ($row['admin_user_id'] === $adminId && ($sessionId === null || $id === $sessionId) && $row['revoked_time'] === null && $row['expires_time'] > $now) {
                $this->update('session', $id, ['revoked_time' => $now, 'revocation_reason' => $reason]);
                $count++;
            }
        }
        return $count;
    }

    public function replaceSession(int $id, string $hash, int $now, int $replacementId): bool
    {
        $row = $this->data['session'][$id];
        if ($this->loseRefresh || $row['revoked_time'] !== null || $row['expires_time'] <= $now || $row['token_hash'] !== $hash) {
            return false;
        }
        $this->update('session', $id, ['revoked_time' => $now, 'revocation_reason' => 'rotated', 'replaced_by_session_id' => $replacementId]);
        return true;
    }
}
