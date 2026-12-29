<?php
declare(strict_types=1);

namespace app\Modules\User\Infrastructure\Persistence;

use app\Modules\User\Domain\Repository\UserAccountRepository;
use app\Modules\User\Infrastructure\Persistence\Model\UserModel;

final class ThinkPhpUserAccountRepository implements UserAccountRepository
{
    private const FIELDS = 'id,username,mobile,email,password_hash,status,nickname,avatar_url,gender,birthday_time,referrer_id,last_login_time,last_login_ip,created_time,updated_time,deleted_time';

    public function findByUsername(string $username): ?array
    {
        $user = UserModel::where('username', $username)->whereNull('deleted_time')->field(self::FIELDS)->find();
        return $user === null || $user->isEmpty() ? null : $user->toArray();
    }

    public function findById(int $userId): ?array
    {
        $user = UserModel::where('id', $userId)->field(self::FIELDS)->find();
        return $user === null || $user->isEmpty() ? null : $user->toArray();
    }

    public function create(array $account): int
    {
        $user = UserModel::create($account);
        return (int) $user->getData('id');
    }

    public function update(int $userId, array $changes): int
    {
        $changes['updated_time'] = time();
        return UserModel::where('id', $userId)->whereNull('deleted_time')->update($changes);
    }
}
