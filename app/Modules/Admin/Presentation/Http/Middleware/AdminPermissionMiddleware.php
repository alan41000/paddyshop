<?php
declare(strict_types=1);

namespace app\Modules\Admin\Presentation\Http\Middleware;

use app\Modules\Admin\Application\AdminAccessService;
use app\Shared\Exception\BusinessException;
use Closure;
use think\Request;
use think\Response;

final class AdminPermissionMiddleware
{
    public function __construct(private readonly AdminAccessService $access)
    {
    }

    public function handle(Request $request, Closure $next, string $permission = ''): Response
    {
        $identity = $request->middleware('admin_identity');
        if (!is_array($identity) || !isset($identity['admin_id'])) {
            throw new BusinessException('ADMIN_SESSION_INVALID', 'Authentication required');
        }
        $this->access->requirePermission((int) $identity['admin_id'], $permission);
        return $next($request);
    }
}
