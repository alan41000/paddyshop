<?php
declare(strict_types=1);

namespace app\Modules\Admin\Presentation\Http\Controller;

use app\BaseController;
use app\Modules\Admin\Application\AdminAuthService;
use app\Modules\Admin\Application\AdminManagementService;
use app\Modules\Admin\Presentation\Http\AdminInput;
use app\Modules\Admin\Presentation\Http\TokenHeader;
use app\Shared\Http\ApiResponse;
use think\response\Json;

final class AdminController extends BaseController
{
    public function __construct(
        \think\App $app,
        private readonly AdminAuthService $auth,
        private readonly AdminManagementService $management,
    ) {
        parent::__construct($app);
    }

    public function login(): Json
    {
        $input = $this->request->only(['username', 'password', 'client_type', 'device_id', 'device_name']);
        AdminInput::check($input, [
            'username' => 'require|string|max:100', 'password' => 'require|string|max:72',
            'client_type' => 'string|max:40', 'device_id' => 'string|max:128', 'device_name' => 'string|max:160',
        ]);
        $client = array_intersect_key($input, array_flip(['client_type', 'device_id', 'device_name']));
        $client['user_agent'] = substr((string) $this->request->header('user-agent', ''), 0, 512);
        return ApiResponse::success($this->auth->login($input['username'], $input['password'], $this->request->ip(), $client));
    }

    public function refresh(): Json
    {
        return ApiResponse::success($this->auth->refresh(
            TokenHeader::fromRequest($this->request), $this->request->ip(),
            ['user_agent' => substr((string) $this->request->header('user-agent', ''), 0, 512)],
        ));
    }

    public function logout(): Json
    {
        return ApiResponse::success(['revoked_sessions' => $this->auth->logout($this->identity())]);
    }

    public function logoutAll(): Json
    {
        return ApiResponse::success(['revoked_sessions' => $this->auth->logout($this->identity(), true)]);
    }

    public function me(): Json
    {
        return ApiResponse::success($this->auth->profile($this->actor()));
    }

    public function sessions(): Json
    {
        return ApiResponse::success(['items' => $this->auth->sessions($this->actor())]);
    }

    public function revokeSession(): Json
    {
        $this->auth->revokeSession($this->actor(), $this->id());
        return ApiResponse::success(['revoked' => true]);
    }

    public function password(): Json
    {
        $input = AdminInput::check($this->request->only(['current_password', 'new_password', 'password_confirmation']), [
            'current_password' => 'require|string|max:72', 'new_password' => 'require|string|max:72',
            'password_confirmation' => 'require|string|max:72',
        ]);
        $this->auth->changeOwnPassword($this->actor(), $input['current_password'], $input['new_password'], $input['password_confirmation']);
        return ApiResponse::success(['password_changed' => true, 'sessions_revoked' => true]);
    }

    public function listing(): Json
    {
        [$page, $perPage] = AdminInput::pagination($this->request->only(['page', 'per_page']));
        $filters = AdminInput::check($this->request->only(['username', 'status']), ['username' => 'string|max:100', 'status' => 'integer|in:1,2']);
        return ApiResponse::success($this->management->listing($this->actor(), 'admin', $page, $perPage, $filters));
    }

    public function detail(): Json
    {
        return ApiResponse::success(['admin' => $this->management->detail($this->actor(), 'admin', $this->id())]);
    }

    public function create(): Json
    {
        $data = AdminInput::account($this->request->only(['username', 'password', 'display_name', 'email', 'status']), true);
        return ApiResponse::success(['admin' => $this->management->saveAdmin($this->actor(), null, $data)]);
    }

    public function update(): Json
    {
        $data = AdminInput::account($this->request->only(['username', 'display_name', 'email', 'status']), false);
        return ApiResponse::success(['admin' => $this->management->saveAdmin($this->actor(), $this->id(), $data)]);
    }

    public function status(): Json
    {
        $input = AdminInput::check($this->request->only(['status']), ['status' => 'require|integer|in:1,2']);
        $this->management->setAdminStatus($this->actor(), $this->id(), (int) $input['status']);
        return ApiResponse::success(['updated' => true]);
    }

    public function resetPassword(): Json
    {
        $input = AdminInput::check($this->request->only(['password']), ['password' => 'require|string|max:72']);
        $this->management->resetPassword($this->actor(), $this->id(), $input['password']);
        return ApiResponse::success(['updated' => true]);
    }

    public function remove(): Json
    {
        $this->management->removeAdmin($this->actor(), $this->id());
        return ApiResponse::success(['deleted' => true]);
    }

    public function roles(): Json
    {
        return ApiResponse::success(['roles' => $this->management->adminRoles($this->actor(), $this->id())]);
    }

    public function assignRoles(): Json
    {
        $ids = AdminInput::ids($this->request->param('role_ids'));
        $this->management->assignRoles($this->actor(), $this->id(), $ids);
        return ApiResponse::success(['updated' => true]);
    }

    private function identity(): array
    {
        $identity = $this->request->middleware('admin_identity');
        if (!is_array($identity) || !isset($identity['admin_id'], $identity['session_id'])) {
            throw new \LogicException('Authenticated identity is missing');
        }
        return $identity;
    }

    private function actor(): int
    {
        return (int) $this->identity()['admin_id'];
    }

    private function id(): int
    {
        return AdminInput::id($this->request->route('id', ''));
    }
}
