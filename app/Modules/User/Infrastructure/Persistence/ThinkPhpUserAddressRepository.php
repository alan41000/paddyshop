<?php
declare(strict_types=1);

namespace app\Modules\User\Infrastructure\Persistence;

use app\Modules\User\Domain\Repository\UserAddressRepository;
use app\Modules\User\Infrastructure\Persistence\Model\RegionModel;
use app\Modules\User\Infrastructure\Persistence\Model\UserAddressModel;
use app\Modules\User\Infrastructure\Persistence\Model\UserModel;

final class ThinkPhpUserAddressRepository implements UserAddressRepository
{
    private const FIELDS = 'id,user_id,label,recipient_name,phone,region_province_id,region_city_id,region_district_id,province_name,city_name,district_name,address_line,postal_code,is_default,created_time,updated_time';

    public function lockOwner(int $userId): bool
    {
        $user = UserModel::where('id', $userId)->lock(true)->find();
        return $user !== null && !$user->isEmpty();
    }

    public function listForUser(int $userId, int $page, int $perPage): array
    {
        $query = UserAddressModel::where('user_id', $userId);
        $total = (int) (clone $query)->count();
        $items = $query->field(self::FIELDS)->order('is_default', 'desc')->order('id', 'desc')
            ->page($page, $perPage)->select()->toArray();
        return ['items' => $items, 'total' => $total];
    }

    public function findForUser(int $userId, int $addressId): ?array
    {
        $address = UserAddressModel::where('user_id', $userId)->where('id', $addressId)->field(self::FIELDS)->find();
        return $address === null || $address->isEmpty() ? null : $address->toArray();
    }

    public function findDefaultForUser(int $userId): ?array
    {
        $address = UserAddressModel::where('user_id', $userId)->where('is_default', true)
            ->field(self::FIELDS)->order('id', 'desc')->find();
        return $address === null || $address->isEmpty() ? null : $address->toArray();
    }

    public function findRegions(array $regionIds): array
    {
        if ($regionIds === []) {
            return [];
        }
        return RegionModel::whereIn('id', array_values(array_unique($regionIds)))
            ->field('id,parent_id,name,level,enabled')->select()->toArray();
    }

    public function listRegionChildren(?int $parentId): array
    {
        $query = RegionModel::where('enabled', true);
        $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId);
        return $query->field('id,parent_id,name,level,code,sort_order')->order('sort_order', 'asc')
            ->order('id', 'asc')->select()->toArray();
    }

    public function create(array $address): int
    {
        $model = UserAddressModel::create($address);
        return (int) $model->getData('id');
    }

    public function updateForUser(int $userId, int $addressId, array $changes): int
    {
        $changes['updated_time'] = time();
        return UserAddressModel::where('user_id', $userId)->where('id', $addressId)->update($changes);
    }

    public function deleteForUser(int $userId, int $addressId): int
    {
        return UserAddressModel::where('user_id', $userId)->where('id', $addressId)->delete();
    }

    public function clearDefaultForUser(int $userId): void
    {
        UserAddressModel::where('user_id', $userId)->where('is_default', true)
            ->update(['is_default' => false, 'updated_time' => time()]);
    }

    public function setDefaultForUser(int $userId, int $addressId): int
    {
        return UserAddressModel::where('user_id', $userId)->where('id', $addressId)
            ->update(['is_default' => true, 'updated_time' => time()]);
    }
}
