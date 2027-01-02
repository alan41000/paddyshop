<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use app\Modules\User\Application\Contract\UnitOfWork;
use app\Modules\User\Application\UserAddressService;
use app\Modules\User\Domain\Repository\UserAddressRepository;
use app\Shared\Exception\BusinessException;

final class MemoryAddresses implements UserAddressRepository
{
    public array $items = [];
    public array $regions = [
        1 => ['id' => 1, 'parent_id' => null, 'level' => 1, 'name' => 'Province', 'enabled' => true],
        2 => ['id' => 2, 'parent_id' => 1, 'level' => 2, 'name' => 'City', 'enabled' => true],
        3 => ['id' => 3, 'parent_id' => 2, 'level' => 3, 'name' => 'District', 'enabled' => true],
        4 => ['id' => 4, 'parent_id' => 9, 'level' => 2, 'name' => 'Other City', 'enabled' => true],
        5 => ['id' => 5, 'parent_id' => 1, 'level' => 2, 'name' => 'Disabled City', 'enabled' => false],
    ];
    private int $nextId = 1;
    public int $ownerLocks = 0;

    public function lockOwner(int $userId): bool { $this->ownerLocks++; return $userId > 0; }
    public function listForUser(int $userId, int $page, int $perPage): array
    {
        $items = array_values(array_filter($this->items, static fn (array $row): bool => $row['user_id'] === $userId));
        usort($items, static fn (array $a, array $b): int => ($b['is_default'] <=> $a['is_default']) ?: ($b['id'] <=> $a['id']));
        return ['items' => array_slice($items, ($page - 1) * $perPage, $perPage), 'total' => count($items)];
    }
    public function findForUser(int $userId, int $addressId): ?array
    {
        $row = $this->items[$addressId] ?? null;
        return $row !== null && $row['user_id'] === $userId ? $row : null;
    }
    public function findDefaultForUser(int $userId): ?array
    {
        foreach ($this->items as $row) if ($row['user_id'] === $userId && $row['is_default']) return $row;
        return null;
    }
    public function findRegions(array $regionIds): array
    {
        return array_values(array_intersect_key($this->regions, array_flip($regionIds)));
    }
    public function listRegionChildren(?int $parentId): array { return []; }
    public function create(array $address): int
    {
        $id = $this->nextId++;
        $this->items[$id] = $address + ['id' => $id, 'created_time' => 1, 'updated_time' => 1];
        return $id;
    }
    public function updateForUser(int $userId, int $addressId, array $changes): int
    {
        if ($this->findForUser($userId, $addressId) === null) return 0;
        $this->items[$addressId] = array_merge($this->items[$addressId], $changes);
        return 1;
    }
    public function deleteForUser(int $userId, int $addressId): int
    {
        if ($this->findForUser($userId, $addressId) === null) return 0;
        unset($this->items[$addressId]);
        return 1;
    }
    public function clearDefaultForUser(int $userId): void
    {
        foreach ($this->items as &$row) if ($row['user_id'] === $userId) $row['is_default'] = false;
    }
    public function setDefaultForUser(int $userId, int $addressId): int
    {
        return $this->updateForUser($userId, $addressId, ['is_default' => true]);
    }
}

final class MemoryAddressUnitOfWork implements UnitOfWork
{
    public function __construct(private MemoryAddresses $addresses) {}
    public function run(callable $operation): mixed
    {
        $snapshot = serialize($this->addresses->items);
        try { return $operation(); }
        catch (Throwable $exception) { $this->addresses->items = unserialize($snapshot); throw $exception; }
    }
}

$repo = new MemoryAddresses();
$service = new UserAddressService($repo, new MemoryAddressUnitOfWork($repo));
$input = [
    'recipient_name' => 'A User', 'phone' => '13800138000', 'region_province_id' => 1,
    'region_city_id' => 2, 'region_district_id' => 3, 'address_line' => 'No. 1 Road',
];
$first = $service->create(10, $input);
check($first['user_id'] === 10 && !$first['is_default'], 'first address follows V1 opt-in default behavior');
check($first['province_name'] === 'Province' && $first['district_name'] === 'District', 'region names are snapshotted');
$second = $service->create(10, $input + ['is_default' => true]);
check($second['is_default'] && !$service->get(10, $first['id'])['is_default'], 'new explicit default replaces old default');
check($repo->ownerLocks === 1, 'default creation locks owner row');
$service->setDefault(10, $first['id']);
check($service->get(10, $first['id'])['is_default'] && !$service->get(10, $second['id'])['is_default'], 'default switch keeps a single owner default');
check($repo->ownerLocks === 2, 'each default mutation locks the owner row');
$service->update(10, $first['id'], ['label' => 'Home']);
check($service->get(10, $first['id'])['label'] === 'Home', 'address allowlist fields update');
try { $service->get(20, $first['id']); throw new RuntimeException('foreign address was visible'); }
catch (BusinessException $expected) { check($expected->errorCode() === 'ADDRESS_NOT_FOUND', 'foreign address is hidden'); }
try { $service->update(20, $first['id'], ['label' => 'Other']); throw new RuntimeException('foreign address was updated'); }
catch (BusinessException $expected) { check($expected->errorCode() === 'ADDRESS_NOT_FOUND', 'foreign address cannot be updated'); }
try { $service->delete(20, $first['id']); throw new RuntimeException('foreign address was deleted'); }
catch (BusinessException $expected) { check($expected->errorCode() === 'ADDRESS_NOT_FOUND', 'foreign address cannot be deleted'); }
try { $service->create(10, array_merge($input, ['region_city_id' => 4])); throw new RuntimeException('unrelated city accepted'); }
catch (BusinessException $expected) { check($expected->errorCode() === 'ADDRESS_REGION_INVALID', 'invalid region ancestry rejected'); }
try { $service->create(10, array_merge($input, ['region_city_id' => 5])); throw new RuntimeException('disabled region accepted'); }
catch (BusinessException $expected) { check($expected->errorCode() === 'ADDRESS_REGION_INVALID', 'disabled region rejected'); }
$service->delete(10, $first['id']);
check($service->default(10) === null, 'deleting default leaves no default, matching V1');

echo "PASS User address create/update/delete/ownership/default/region behavior\n";
