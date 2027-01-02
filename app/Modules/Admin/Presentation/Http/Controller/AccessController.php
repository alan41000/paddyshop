<?php
declare(strict_types=1);

namespace app\Modules\Admin\Presentation\Http\Controller;

use app\BaseController;
use app\Modules\Admin\Application\AdminAccessService;
use app\Modules\Admin\Application\AdminManagementService;
use app\Modules\Admin\Presentation\Http\AdminInput;
use app\Shared\Http\ApiResponse;
use think\response\Json;

final class AccessController extends BaseController
{
    private const ROLE_FIELDS = ['code', 'name', 'description', 'enabled'];
    private const PERMISSION_FIELDS = ['parent_id', 'code', 'name', 'permission_key', 'route_path', 'component', 'icon', 'permission_type', 'sort_order', 'enabled'];

    public function __construct(
        \think\App $app,
        private readonly AdminManagementService $management,
        private readonly AdminAccessService $access,
    ) {
        parent::__construct($app);
    }

    public function listing(): Json
    {
        [$page, $perPage] = AdminInput::pagination($this->request->only(['page', 'per_page']));
        $filters = AdminInput::check($this->request->only(['code', 'enabled', 'permission_type']), [
            'code' => 'string|max:100', 'enabled' => 'boolean', 'permission_type' => 'integer|in:0,1,2',
        ]);
        if (isset($filters['enabled'])) {
            if (!in_array($filters['enabled'], [true, false, 0, 1, '0', '1'], true)) {
                throw new \think\exception\ValidateException('Invalid enabled value');
            }
            $filters['enabled'] = in_array($filters['enabled'], [true, 1, '1'], true);
        }
        return ApiResponse::success($this->management->listing($this->actor(), $this->resource(), $page, $perPage, $filters));
    }

    public function detail(): Json
    {
        return ApiResponse::success([$this->resource() => $this->management->detail($this->actor(), $this->resource(), $this->id())]);
    }

    public function create(): Json
    {
        return $this->save(null);
    }

    public function update(): Json
    {
        return $this->save($this->id());
    }

    public function status(): Json
    {
        $data = $this->request->only(['enabled']);
        $this->validate($data, ['enabled' => 'require|boolean']);
        $data = $this->resource() === 'role' ? AdminInput::role($data, false) : AdminInput::permission($data, false);
        if ($this->resource() === 'role') {
            $this->management->saveRole($this->actor(), $this->id(), $data);
        } else {
            $this->management->savePermission($this->actor(), $this->id(), $data);
        }
        return ApiResponse::success(['updated' => true]);
    }

    public function remove(): Json
    {
        if ($this->resource() === 'role') {
            $this->management->removeRole($this->actor(), $this->id());
        } else {
            $this->management->removePermission($this->actor(), $this->id());
        }
        return ApiResponse::success(['deleted' => true]);
    }

    public function permissions(): Json
    {
        return ApiResponse::success(['permissions' => $this->management->rolePermissions($this->actor(), $this->id())]);
    }

    public function assignPermissions(): Json
    {
        $ids = AdminInput::ids($this->request->param('permission_ids'));
        $this->management->assignPermissions($this->actor(), $this->id(), $ids);
        return ApiResponse::success(['updated' => true]);
    }

    public function users(): Json
    {
        [$page, $perPage] = AdminInput::pagination($this->request->only(['page', 'per_page']));
        return ApiResponse::success($this->management->roleUsers($this->actor(), $this->id(), $page, $perPage));
    }

    public function menus(): Json
    {
        return ApiResponse::success(['items' => $this->access->menus($this->actor())]);
    }

    public function tree(): Json
    {
        return ApiResponse::success(['items' => $this->management->permissionTree($this->actor())]);
    }

    private function save(?int $id): Json
    {
        if ($this->resource() === 'role') {
            $data = AdminInput::role($this->request->only(self::ROLE_FIELDS), $id === null);
            return ApiResponse::success(['role' => $this->management->saveRole($this->actor(), $id, $data)]);
        }
        $data = AdminInput::permission($this->request->only(self::PERMISSION_FIELDS), $id === null);
        return ApiResponse::success(['permission' => $this->management->savePermission($this->actor(), $id, $data)]);
    }

    private function actor(): int
    {
        $identity = $this->request->middleware('admin_identity');
        if (!is_array($identity) || !isset($identity['admin_id'])) {
            throw new \LogicException('Authenticated identity is missing');
        }
        return (int) $identity['admin_id'];
    }

    private function id(): int
    {
        return AdminInput::id($this->request->route('id', ''));
    }

    private function resource(): string
    {
        $resource = $this->request->rule()?->getOption('admin_resource');
        if (!in_array($resource, ['role', 'permission'], true)) {
            throw new \LogicException('Server resource declaration is missing');
        }
        return $resource;
    }
}
