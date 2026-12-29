<?php
declare(strict_types=1);

namespace app\Modules\User\Presentation\Http\Controller;

use app\BaseController;
use app\Modules\User\Application\UserAuthService;
use app\Modules\User\Presentation\Http\TokenHeader;
use app\Modules\User\Presentation\Http\UserAuthValidator;
use app\Shared\Http\ApiResponse;
use think\response\Json;

final class AuthController extends BaseController
{
    public function __construct(\think\App $app, private readonly UserAuthService $users)
    {
        parent::__construct($app);
    }

    public function register(): Json
    {
        $input = $this->request->only(['username', 'password']);
        $this->validate($input, UserAuthValidator::class . '.register');
        return ApiResponse::success(['user' => $this->users->register($input['username'], $input['password'])]);
    }

    public function login(): Json
    {
        $input = $this->request->only(['username', 'password', 'client_type', 'device_id', 'device_name']);
        $this->validate($input, UserAuthValidator::class . '.login');
        $client = array_intersect_key($input, array_flip(['client_type', 'device_id', 'device_name']));
        $client['user_agent'] = substr((string) $this->request->header('user-agent', ''), 0, 512);
        return ApiResponse::success($this->users->login(
            $input['username'],
            $input['password'],
            $this->request->ip(),
            $client,
        ))->header(['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    public function refresh(): Json
    {
        $identity = $this->identity();
        $token = TokenHeader::fromRequest($this->request);
        $client = [
            'user_agent' => substr((string) $this->request->header('user-agent', ''), 0, 512),
        ];
        return ApiResponse::success($this->users->refresh($identity, $token, $this->request->ip(), $client))
            ->header(['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    public function logout(): Json
    {
        $this->users->logout($this->identity());
        return ApiResponse::success(['logged_out' => true]);
    }

    public function logoutAll(): Json
    {
        $count = $this->users->logoutAll((int) $this->identity()['user_id']);
        return ApiResponse::success(['revoked_sessions' => $count]);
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
