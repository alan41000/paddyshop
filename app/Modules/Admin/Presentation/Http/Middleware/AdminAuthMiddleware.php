<?php
declare(strict_types=1);

namespace app\Modules\Admin\Presentation\Http\Middleware;

use app\Modules\Admin\Application\AdminAuthService;
use app\Modules\Admin\Presentation\Http\TokenHeader;
use Closure;
use think\Request;
use think\Response;

final class AdminAuthMiddleware
{
    public function __construct(private readonly AdminAuthService $auth)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $request->withMiddleware(['admin_identity' => $this->auth->authenticate(TokenHeader::fromRequest($request))]);
        return $next($request);
    }
}
