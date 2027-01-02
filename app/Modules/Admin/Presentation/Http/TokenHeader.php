<?php
declare(strict_types=1);

namespace app\Modules\Admin\Presentation\Http;

use app\Shared\Exception\BusinessException;
use think\Request;

final class TokenHeader
{
    public static function fromRequest(Request $request): string
    {
        $header = trim((string) $request->header('authorization', ''));
        if (preg_match('/^Bearer\s+(.+)$/i', $header, $match)) {
            return trim($match[1]);
        }
        throw new BusinessException('ADMIN_SESSION_INVALID', 'Authentication required');
    }
}
