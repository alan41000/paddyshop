<?php
declare(strict_types=1);

namespace app\Modules\Admin\Domain\Repository;

/** Arrays cross this boundary; no ORM objects escape Infrastructure. */
interface AdminRepository
{
    public function transaction(callable $operation): mixed;

    /** Serialize security mutations by locking existing roles in ID order. */
    public function lockSecurity(): void;

    public function find(string $resource, int $id, bool $lock = false): ?array;

    public function findBy(string $resource, string $field, string $value): ?array;

    public function page(string $resource, int $page, int $perPage, array $filters = []): array;

    public function all(string $resource): array;

    public function create(string $resource, array $data): int;

    public function update(string $resource, int $id, array $data): void;

    public function delete(string $resource, int $id): void;

    public function roles(int $adminId): array;

    public function permissions(int $roleId): array;

    public function roleUsers(int $roleId, int $page, int $perPage): array;

    public function replaceRoles(int $adminId, array $roleIds): void;

    public function replacePermissions(int $roleId, array $permissionIds): void;

    public function sessions(int $adminId, int $now): array;

    public function revokeSessions(int $adminId, int $now, string $reason, ?int $sessionId = null): int;

    public function replaceSession(int $id, string $hash, int $now, int $replacementId): bool;
}
