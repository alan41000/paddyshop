<?php
declare(strict_types=1);

namespace app\Modules\User\Presentation\Http\Middleware;

use app\Modules\User\Application\UserAuthService;
use app\Modules\User\Presentation\Http\TokenHeader;
use Closure;
use think\Request;
use think\Response;

final class UserAuthMiddleware
{
    public function __construct(private readonly UserAuthService $users)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $request->withMiddleware([
            'user_identity' => $this->users->authenticate(TokenHeader::fromRequest($request)),
        ]);
        return $next($request);
    }
}
