<?php
declare(strict_types=1);

namespace app;

use app\Shared\Exception\BusinessException;
use app\Shared\Http\ApiResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\Handle;
use think\exception\HttpException;
use think\exception\HttpResponseException;
use think\exception\ValidateException;
use think\Response;
use Throwable;

class ExceptionHandle extends Handle
{
    private ?\WeakMap $errorIds = null;

    private function errorId(Throwable $exception): string
    {
        $this->errorIds ??= new \WeakMap();
        return $this->errorIds[$exception] ??= bin2hex(random_bytes(12));
    }

    public function report(Throwable $exception): void
    {
        if ($exception instanceof BusinessException && in_array($exception->errorCode(), [
            'ADMIN_INVALID_CREDENTIALS', 'ADMIN_SESSION_INVALID', 'ADMIN_FORBIDDEN', 'ADMIN_RATE_LIMITED',
        ], true)) {
            $this->app->log->record(json_encode([
                'event' => 'admin_security_rejection', 'code' => $exception->errorCode(),
            ], JSON_THROW_ON_ERROR), 'warning');
        }
        if (
            $exception instanceof HttpResponseException || $exception instanceof BusinessException
            || $exception instanceof ValidateException || $exception instanceof DataNotFoundException
            || $exception instanceof ModelNotFoundException
            || ($exception instanceof HttpException && $exception->getStatusCode() < 500)
        ) {
            return;
        }

        // Exception messages/traces may contain SQL and credentials. Only log safe metadata.
        $this->app->log->record(json_encode([
            'event' => 'unhandled_exception',
            'error_id' => $this->errorId($exception),
            'exception' => get_class($exception),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'error');
    }

    public function render($request, Throwable $e): Response
    {
        if ($e instanceof HttpResponseException) {
            return $e->getResponse();
        }

        $status = 500;
        $code = 'INTERNAL_ERROR';
        $message = 'Internal server error';
        $headers = [];
        if ($e instanceof BusinessException) {
            $status = match ($e->errorCode()) {
                'ADMIN_INVALID_CREDENTIALS', 'ADMIN_SESSION_INVALID' => 401,
                'ADMIN_FORBIDDEN' => 403,
                'ADMIN_NOT_FOUND' => 404,
                'ADMIN_INPUT_INVALID' => 422,
                'ADMIN_RATE_LIMITED' => 429,
                'INVALID_CREDENTIALS', 'SESSION_INVALID' => 401,
                'SESSION_NOT_FOUND' => 404,
                'ADDRESS_NOT_FOUND' => 404,
                'ADDRESS_REGION_INVALID' => 422,
                'AUTH_RATE_LIMITED' => 429,
                default => 409,
            };
            [$code, $message] = [$e->errorCode(), $e->getMessage()];
            if (str_starts_with($code, 'ADMIN_')) {
                $headers['Cache-Control'] = 'no-store';
                if ($status === 401) {
                    $headers['WWW-Authenticate'] = 'Bearer';
                }
            }
        } elseif ($e instanceof ValidateException) {
            // Do not echo submitted values or arbitrary validator messages.
            [$status, $code, $message] = [422, 'VALIDATION_ERROR', 'Request validation failed'];
        } elseif ($e instanceof DataNotFoundException || $e instanceof ModelNotFoundException) {
            [$status, $code, $message] = [404, 'NOT_FOUND', 'Resource not found'];
        } elseif ($e instanceof HttpException) {
            $status = $e->getStatusCode();
            $headers = $e->getHeaders();
            [$code, $message] = match ($status) {
                400 => ['BAD_REQUEST', 'Bad request'],
                401 => ['UNAUTHENTICATED', 'Authentication required'],
                403 => ['FORBIDDEN', 'Permission denied'],
                404 => ['NOT_FOUND', 'Resource not found'],
                405 => ['METHOD_NOT_ALLOWED', 'Method not allowed'],
                429 => ['TOO_MANY_REQUESTS', 'Too many requests'],
                default => $status >= 500
                    ? ['INTERNAL_ERROR', 'Internal server error'] : ['HTTP_ERROR', 'Request rejected'],
            };
        }

        return ApiResponse::error($code, $message, $status, $this->errorId($e))->header($headers);
    }
}
