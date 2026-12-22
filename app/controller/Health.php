<?php
declare(strict_types=1);

namespace app\controller;

use app\Shared\Http\ApiResponse;
use think\response\Json;

final class Health
{
    /** Liveness only. Does not query the database or expose configuration. */
    public function index(): Json
    {
        return ApiResponse::success(['status' => 'ok']);
    }
}
