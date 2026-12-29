<?php
declare(strict_types=1);

namespace app\Modules\User\Presentation\Http;

use app\Shared\Exception\BusinessException;
use think\Request;

final class TokenHeader
{
    public static function fromRequest(Request $request): string
    {
        $header = $request->header('authorization', '');
        if (!preg_match('/^Bearer\s+([A-Za-z0-9_-]{43})$/D', trim($header), $matches)) {
            throw new BusinessException('SESSION_INVALID', 'Authentication required');
        }
        return $matches[1];
    }
}
