<?php
declare(strict_types=1);

namespace app\Modules\User\Domain\Repository;

interface UserAccountRepository
{
    public function findByUsername(string $username): ?array;

    public function findById(int $userId): ?array;

    public function create(array $account): int;

    public function update(int $userId, array $changes): int;
}
