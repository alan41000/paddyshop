<?php
declare(strict_types=1);

namespace app\Modules\Admin\Presentation\Http\Middleware;

use Closure;
use think\Request;
use think\Response;

/** Route metadata is server-owned. No declaration means deny, including for super admins. */
final class AdminRouteGuard
{
    public function __construct(
        private readonly AdminAuthMiddleware $authentication,
        private readonly AdminPermissionMiddleware $authorization,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $declaration = $request->rule()?->getOption('admin_access');
        if ($declaration === 'public') {
            return $next($request)->header(['Cache-Control' => 'no-store']);
        }
        return $this->authentication->handle($request, function (Request $request) use ($next, $declaration): Response {
            if ($declaration === 'self') {
                return $next($request)->header(['Cache-Control' => 'no-store']);
            }
            return $this->authorization->handle($request, $next, is_string($declaration) ? $declaration : '')->header(['Cache-Control' => 'no-store']);
        });
    }
}
