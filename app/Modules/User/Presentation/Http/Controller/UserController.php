<?php
declare(strict_types=1);

namespace app\Modules\User\Presentation\Http\Controller;

use app\BaseController;
use app\Modules\User\Application\UserAuthService;
use app\Modules\User\Presentation\Http\UserAuthValidator;
use app\Shared\Exception\BusinessException;
use app\Shared\Http\ApiResponse;
use think\exception\ValidateException;
use think\response\Json;

final class UserController extends BaseController
{
    public function __construct(\think\App $app, private readonly UserAuthService $users)
    {
        parent::__construct($app);
    }

    public function profile(): Json
    {
        return ApiResponse::success(['user' => $this->users->profile((int) $this->identity()['user_id'])]);
    }

    public function updateProfile(): Json
    {
        $input = $this->request->only(['nickname', 'avatar_url', 'gender', 'birthday_time']);
        if ($input === []) {
            throw new ValidateException('Provide at least one profile field');
        }
        $this->validate($input, UserAuthValidator::class . '.profile');
        foreach (['gender', 'birthday_time'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = (int) $input[$field];
            }
        }
        return ApiResponse::success(['user' => $this->users->updateProfile((int) $this->identity()['user_id'], $input)]);
    }

    public function changePassword(): Json
    {
        $input = $this->request->only(['current_password', 'new_password', 'password_confirmation']);
        $this->validate($input, UserAuthValidator::class . '.password');
        $this->users->changePassword(
            (int) $this->identity()['user_id'],
            $input['current_password'],
            $input['new_password'],
            $input['password_confirmation'],
        );
        return ApiResponse::success(['password_changed' => true, 'sessions_revoked' => true]);
    }

    public function sessions(): Json
    {
        return ApiResponse::success(['items' => $this->users->sessions((int) $this->identity()['user_id'])]);
    }

    public function revokeSession(): Json
    {
        $id = (string) $this->request->route('id', '');
        if (!ctype_digit($id) || (int) $id < 1) {
            throw new BusinessException('SESSION_NOT_FOUND', 'Session not found');
        }
        if (!$this->users->revokeSession((int) $this->identity()['user_id'], (int) $id)) {
            throw new BusinessException('SESSION_NOT_FOUND', 'Session not found');
        }
        return ApiResponse::success(['revoked' => true]);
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
