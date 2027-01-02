<?php
declare(strict_types=1);

namespace app\Modules\User\Domain\Repository;

interface UserAddressRepository
{
    public function lockOwner(int $userId): bool;

    public function listForUser(int $userId, int $page, int $perPage): array;

    public function findForUser(int $userId, int $addressId): ?array;

    public function findDefaultForUser(int $userId): ?array;

    public function findRegions(array $regionIds): array;

    public function listRegionChildren(?int $parentId): array;

    public function create(array $address): int;

    public function updateForUser(int $userId, int $addressId, array $changes): int;

    public function deleteForUser(int $userId, int $addressId): int;

    public function clearDefaultForUser(int $userId): void;

    public function setDefaultForUser(int $userId, int $addressId): int;
}
