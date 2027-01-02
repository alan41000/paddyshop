<?php
declare(strict_types=1);

namespace app\Modules\User\Presentation\Http\Controller;

use app\BaseController;
use app\Modules\User\Application\UserAddressService;
use app\Modules\User\Presentation\Http\UserAddressValidator;
use app\Shared\Http\ApiResponse;
use think\response\Json;

final class UserAddressController extends BaseController
{
    public function __construct(\think\App $app, private readonly UserAddressService $addresses)
    {
        parent::__construct($app);
    }

    public function index(): Json
    {
        $rawPage = $this->request->get('page', 1);
        $rawPerPage = $this->request->get('per_page', 20);
        (new \think\Validate())->rule(['page' => 'integer|between:1,1000000', 'per_page' => 'integer|between:1,100'])
            ->failException(true)->check(['page' => $rawPage, 'per_page' => $rawPerPage]);
        $page = (int) $rawPage;
        $perPage = (int) $rawPerPage;
        $result = $this->addresses->list((int) $this->identity()['user_id'], $page, $perPage);
        return ApiResponse::page($result['items'], $result['total'], $page, $perPage);
    }

    public function show(): Json
    {
        return ApiResponse::success(['address' => $this->addresses->get((int) $this->identity()['user_id'], $this->addressId())]);
    }

    public function create(): Json
    {
        $input = $this->request->only(['label', 'recipient_name', 'phone', 'region_province_id', 'region_city_id', 'region_district_id', 'address_line', 'postal_code', 'is_default']);
        $input = UserAddressValidator::address($input, true);
        return ApiResponse::success(['address' => $this->addresses->create((int) $this->identity()['user_id'], $input)]);
    }

    public function update(): Json
    {
        $input = $this->request->only(['label', 'recipient_name', 'phone', 'region_province_id', 'region_city_id', 'region_district_id', 'address_line', 'postal_code', 'is_default']);
        $input = UserAddressValidator::address($input, false);
        return ApiResponse::success(['address' => $this->addresses->update((int) $this->identity()['user_id'], $this->addressId(), $input)]);
    }

    public function delete(): Json
    {
        $this->addresses->delete((int) $this->identity()['user_id'], $this->addressId());
        return ApiResponse::success(['deleted' => true]);
    }

    public function setDefault(): Json
    {
        return ApiResponse::success(['address' => $this->addresses->setDefault((int) $this->identity()['user_id'], $this->addressId())]);
    }

    public function default(): Json
    {
        return ApiResponse::success(['address' => $this->addresses->default((int) $this->identity()['user_id'])]);
    }

    public function regions(): Json
    {
        $rawParentId = $this->request->get('parent_id');
        $parentId = $rawParentId === null || $rawParentId === '' ? null : UserAddressValidator::id($rawParentId);
        return ApiResponse::success(['items' => $this->addresses->regionChildren($parentId)]);
    }

    private function addressId(): int
    {
        return UserAddressValidator::id($this->request->route('id', ''));
    }

    private function identity(): array
    {
        $identity = $this->request->middleware('user_identity');
        if (!is_array($identity) || !isset($identity['user_id'], $identity['session_id'])) {
            throw new \LogicException('Authenticated identity is missing');
        }
        return $identity;
    }
}
