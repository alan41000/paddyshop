<?php
declare(strict_types=1);

namespace app\Shared\Http;

use think\response\Json;
use think\Response;

/** Backend-local candidate envelope; not an approved cross-repository contract. */
final class ApiResponse
{
    public static function success(mixed $data = null): Json
    {
        return Response::create(['code' => 'OK', 'message' => 'Success', 'data' => $data], 'json');
    }

    public static function error(string $code, string $message, int $status, string $errorId): Json
    {
        return Response::create([
            'code' => $code,
            'message' => $message,
            'data' => null,
            'error_id' => $errorId,
        ], 'json', $status);
    }

    public static function page(array $items, int $total, int $page, int $perPage): Json
    {
        if ($total < 0 || $page < 1 || $perPage < 1) {
            throw new \InvalidArgumentException('Invalid pagination metadata');
        }

        return self::success([
            'items' => $items,
            'pagination' => ['total' => $total, 'page' => $page, 'per_page' => $perPage],
        ]);
    }
}
