<?php
declare(strict_types=1);

namespace app\Modules\User\Application;

use app\Modules\User\Application\Contract\UnitOfWork;
use app\Modules\User\Domain\Repository\UserAddressRepository;
use app\Shared\Exception\BusinessException;

final class UserAddressService
{
    private const FIELDS = [
        'label', 'recipient_name', 'phone', 'region_province_id', 'region_city_id',
        'region_district_id', 'address_line', 'postal_code', 'is_default',
    ];

    public function __construct(private UserAddressRepository $addresses, private UnitOfWork $unitOfWork)
    {
    }

    public function list(int $userId, int $page, int $perPage): array
    {
        return $this->addresses->listForUser($userId, $page, $perPage);
    }

    public function get(int $userId, int $addressId): array
    {
        return $this->addresses->findForUser($userId, $addressId)
            ?? throw new BusinessException('ADDRESS_NOT_FOUND', 'Address not found');
    }

    public function default(int $userId): ?array
    {
        return $this->addresses->findDefaultForUser($userId);
    }

    public function regionChildren(?int $parentId): array
    {
        return $this->addresses->listRegionChildren($parentId);
    }

    public function create(int $userId, array $input): array
    {
        $data = $this->normalize($input);
        $this->applyRegions($data);
        $id = $this->unitOfWork->run(function () use ($userId, $data): int {
            $this->lockOwner($userId);
            if ($data['is_default']) {
                $this->addresses->clearDefaultForUser($userId);
            }
            return $this->addresses->create(['user_id' => $userId] + $data);
        });
        return $this->get($userId, $id);
    }

    public function update(int $userId, int $addressId, array $input): array
    {
        $current = $this->get($userId, $addressId);
        $data = $this->normalize(array_merge(array_intersect_key($current, array_flip(self::FIELDS)), $input));
        $this->applyRegions($data);
        $this->unitOfWork->run(function () use ($userId, $addressId, $data): void {
            if ($data['is_default']) {
                $this->lockOwner($userId);
                $this->addresses->clearDefaultForUser($userId);
            }
            if ($this->addresses->updateForUser($userId, $addressId, $data) !== 1) {
                throw new BusinessException('ADDRESS_NOT_FOUND', 'Address not found');
            }
        });
        return $this->get($userId, $addressId);
    }

    public function delete(int $userId, int $addressId): void
    {
        $this->unitOfWork->run(function () use ($userId, $addressId): void {
            $this->get($userId, $addressId);
            if ($this->addresses->deleteForUser($userId, $addressId) !== 1) {
                throw new BusinessException('ADDRESS_NOT_FOUND', 'Address not found');
            }
        });
    }

    public function setDefault(int $userId, int $addressId): array
    {
        $this->unitOfWork->run(function () use ($userId, $addressId): void {
            $this->lockOwner($userId);
            $this->get($userId, $addressId);
            $this->addresses->clearDefaultForUser($userId);
            if ($this->addresses->setDefaultForUser($userId, $addressId) !== 1) {
                throw new BusinessException('ADDRESS_NOT_FOUND', 'Address not found');
            }
        });
        return $this->get($userId, $addressId);
    }

    private function lockOwner(int $userId): void
    {
        if (!$this->addresses->lockOwner($userId)) {
            throw new BusinessException('SESSION_INVALID', 'Authentication required');
        }
    }

    private function normalize(array $input): array
    {
        $data = array_intersect_key($input, array_flip(self::FIELDS));
        foreach (['label', 'postal_code', 'region_district_id'] as $field) {
            if (!isset($data[$field]) || $data[$field] === '') {
                $data[$field] = null;
            }
        }
        $data['region_province_id'] = (int) $data['region_province_id'];
        $data['region_city_id'] = (int) $data['region_city_id'];
        $data['region_district_id'] = $data['region_district_id'] === null ? null : (int) $data['region_district_id'];
        $data['is_default'] = (bool) ($data['is_default'] ?? false);
        $data['label'] = $data['label'] === null ? null : trim((string) $data['label']);
        $data['postal_code'] = $data['postal_code'] === null ? null : trim((string) $data['postal_code']);
        $data['recipient_name'] = trim((string) $data['recipient_name']);
        $data['phone'] = trim((string) $data['phone']);
        $data['address_line'] = trim((string) $data['address_line']);
        return $data;
    }

    private function applyRegions(array &$data): void
    {
        $ids = array_values(array_filter([
            $data['region_province_id'], $data['region_city_id'], $data['region_district_id'],
        ], static fn (?int $id): bool => $id !== null));
        $regions = [];
        foreach ($this->addresses->findRegions($ids) as $region) {
            if (!$region['enabled']) {
                throw new BusinessException('ADDRESS_REGION_INVALID', 'Address region is invalid');
            }
            $regions[(int) $region['id']] = $region;
        }
        $province = $regions[$data['region_province_id']] ?? null;
        $city = $regions[$data['region_city_id']] ?? null;
        $district = $data['region_district_id'] === null ? null : ($regions[$data['region_district_id']] ?? null);
        if ($province === null || (int) $province['level'] !== 1
            || $city === null || (int) $city['level'] !== 2 || (int) $city['parent_id'] !== (int) $province['id']
            || ($district !== null && ((int) $district['level'] !== 3 || (int) $district['parent_id'] !== (int) $city['id']))) {
            throw new BusinessException('ADDRESS_REGION_INVALID', 'Address region is invalid');
        }
        $data['province_name'] = $province['name'];
        $data['city_name'] = $city['name'];
        $data['district_name'] = $district['name'] ?? null;
    }
}
