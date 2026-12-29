<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use app\BaseController;
use app\Shared\Exception\BusinessException;
use app\Shared\Http\ApiResponse;
use think\exception\HttpException;
use think\exception\HttpResponseException;

$path = $argv[1] ?? 'health';
$app = testApp();
// Even debug mode must not expose exception details in our HTTP error boundary.
$app->debug(true);
$request = $app->make('request', [], true);
$request->setMethod('GET')->setPathinfo($path)->withServer([
    'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/' . $path, 'SCRIPT_NAME' => '/index.php',
]);
$app->instance('request', $request);
$loader = require dirname(__DIR__, 2) . '/vendor/autoload.php';
$loader->addPsr4('app\\Modules\\FoundationProbe\\', dirname(__DIR__) . '/Fixtures/Module');
$app->route->get('foundation-probe/module', '\\app\\Modules\\FoundationProbe\\Probe@value');
$request->withGet(['name' => $path === 'foundation-probe/invalid' ? [] : 'Probe']);
$validationAction = function () use ($app) {
    $controller = new class ($app) extends BaseController {
        public function probe(): think\response\Json
        {
            $input = $this->request->only(['name']);
            $this->validate($input, ['name' => 'require|string|alpha|max:20']);
            return ApiResponse::success(['valid' => true]);
        }
    };
    return $controller->probe();
};
$app->route->get('foundation-probe/valid', $validationAction);
$app->route->get('foundation-probe/invalid', $validationAction);
$app->route->get('foundation-probe/business', function () {
    throw new BusinessException('PROBE_REJECTED', 'Operation rejected');
});
foreach ([
    'invalid-credentials' => 'INVALID_CREDENTIALS',
    'invalid-session' => 'SESSION_INVALID',
    'missing-session' => 'SESSION_NOT_FOUND',
    'rate-limited' => 'AUTH_RATE_LIMITED',
] as $suffix => $code) {
    $app->route->get('foundation-probe/' . $suffix, function () use ($code) {
        throw new BusinessException($code, 'Safe public message');
    });
}
foreach (['auth' => 401, 'forbidden' => 403, 'missing' => 404] as $suffix => $status) {
    $app->route->get('foundation-probe/' . $suffix, function () use ($status) {
        throw new HttpException($status, 'secret-http-message');
    });
}
$app->route->get('foundation-probe/system', function () {
    throw new RuntimeException('secret-token SELECT password FROM private_table');
});
$app->route->get('foundation-probe/database', function () {
    // Error mapping test only; this is not a database compatibility test.
    throw new PDOException('secret-token SELECT password FROM private_table');
});
$app->route->get('foundation-probe/response', function () {
    throw new HttpResponseException(ApiResponse::success(['early' => true]));
});
$response = $app->http->run($request);
$expectedStatus = match ($path) {
    'foundation-probe/invalid' => 422,
    'foundation-probe/business' => 409,
    'foundation-probe/invalid-credentials', 'foundation-probe/invalid-session' => 401,
    'foundation-probe/missing-session' => 404,
    'foundation-probe/rate-limited' => 429,
    'foundation-probe/auth' => 401,
    'foundation-probe/forbidden' => 403,
    'foundation-probe/missing', 'foundation-nonexistent-controller/index' => 404,
    'foundation-probe/system', 'foundation-probe/database' => 500,
    default => 200,
};
check($response->getCode() === $expectedStatus, 'HTTP status: ' . $path);
$content = $response->getContent();
check(!str_contains($content, 'secret-') && !str_contains($content, 'private_table'), 'response redaction');
if ($path === '') {
    check(str_contains($content, 'thinkphp.cn/welcome'), 'original welcome controller');
} elseif ($path === 'think') {
    check($content === 'hello,ThinkPHP8!', 'original route');
} elseif ($path === 'hello/Test') {
    check($content === 'hello,Test', 'original controller');
} elseif ($path === 'foundation-probe/module') {
    check($content === 'autoload-ok', 'module class route');
} else {
    $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
    if ($expectedStatus === 200) {
        check($data['code'] === 'OK', 'success envelope');
        if ($path === 'health') {
            check($data['data'] === ['status' => 'ok'], 'health payload');
        }
    } else {
        check($data['data'] === null && strlen($data['error_id']) === 24, 'error envelope');
        check($data['code'] === match ($path) {
            'foundation-probe/invalid-credentials' => 'INVALID_CREDENTIALS',
            'foundation-probe/invalid-session' => 'SESSION_INVALID',
            'foundation-probe/missing-session' => 'SESSION_NOT_FOUND',
            'foundation-probe/rate-limited' => 'AUTH_RATE_LIMITED',
            default => match ($expectedStatus) {
            422 => 'VALIDATION_ERROR', 409 => 'PROBE_REJECTED', 401 => 'UNAUTHENTICATED',
            403 => 'FORBIDDEN', 404 => 'NOT_FOUND', default => 'INTERNAL_ERROR',
            },
        }, 'error code');
    }
}
$app->http->end($response);
if ($expectedStatus === 500) {
    $logged = '';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app->getRuntimePath(), FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() === 'log') {
            $logged .= file_get_contents($file->getPathname());
        }
    }
    check(str_contains($logged, $data['error_id']), 'error persisted with correlation id');
    check(!str_contains($logged, 'secret-token') && !str_contains($logged, 'private_table'), 'log redaction');
}
echo 'PASS HTTP ' . $path . "\n";
