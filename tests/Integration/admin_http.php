<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Fixtures/MemoryAdminRepository.php';

use app\Modules\Admin\Application\AdminAccessService;
use app\Modules\Admin\Application\AdminAuthService;
use app\Modules\Admin\Application\AdminManagementService;
use app\Modules\Admin\Application\Contract\LoginRateLimiter;
use app\Modules\Admin\Domain\Repository\AdminRepository;
use app\Modules\Admin\Presentation\Http\Middleware\AdminRouteGuard;
use tests\Fixtures\MemoryAdminRepository;

$app = testApp();
$repository = new MemoryAdminRepository();
$limiter = new class implements LoginRateLimiter {
    public function assertAllowed(string $username, string $ipAddress, int $now): void {}
    public function recordFailure(string $username, string $ipAddress, int $now): void {}
    public function clear(string $username, string $ipAddress): void {}
};
$app->bind(AdminRepository::class, fn () => $repository);
$app->bind(LoginRateLimiter::class, fn () => $limiter);
$access = new AdminAccessService($repository);
$auth = new AdminAuthService($repository, $access, $limiter);
$management = new AdminManagementService($repository, $access);
$password = bin2hex(random_bytes(16));
$root = $management->bootstrap('http_admin', $password);
$login = $auth->login('http_admin', $password, '127.0.0.1', []);
$worker = $management->saveAdmin($root, null, ['username' => 'http_worker', 'password' => $password]);
$workerLogin = $auth->login('http_worker', $password, '127.0.0.1', []);
$case = $argv[1] ?? 'login';
$method = 'GET';
$path = 'admin/v1/auth/me';
$token = $login['token'];
$body = [];
$expected = 200;
$expectedCode = 'OK';
switch ($case) {
    case 'login':
        $method = 'POST';
        $path = 'admin/v1/auth/login';
        $token = '';
        $body = ['username' => 'http_admin', 'password' => $password];
        break;
    case 'bad-login':
        $method = 'POST';
        $path = 'admin/v1/auth/login';
        $token = '';
        $body = ['username' => 'http_admin', 'password' => 'incorrect-password'];
        $expected = 401;
        $expectedCode = 'ADMIN_INVALID_CREDENTIALS';
        break;
    case 'anonymous':
        $token = '';
        $expected = 401;
        $expectedCode = 'ADMIN_SESSION_INVALID';
        break;
    case 'consumer-token':
        // Correct token shape, but no record in admin_session.
        $token = \app\Modules\Admin\Domain\AdminPolicy::token();
        $expected = 401;
        $expectedCode = 'ADMIN_SESSION_INVALID';
        break;
    case 'forbidden':
        $path = 'admin/v1/admins';
        $token = $workerLogin['token'];
        $expected = 403;
        $expectedCode = 'ADMIN_FORBIDDEN';
        break;
    case 'undeclared':
        $path = 'admin-probe/undeclared';
        $app->route->get($path, fn () => json(['unexpected' => true]))->middleware(AdminRouteGuard::class);
        $expected = 403;
        $expectedCode = 'ADMIN_FORBIDDEN';
        break;
    case 'suffix':
        $path = 'admin/v1/admins/1/unexpected';
        $expected = 404;
        $expectedCode = 'NOT_FOUND';
        break;
    case 'invalid-page':
        $path = 'admin/v1/admins';
        $expected = 422;
        $expectedCode = 'VALIDATION_ERROR';
        break;
    case 'assign-invalid':
        $path = 'admin/v1/admins/' . $worker['id'] . '/roles';
        $method = 'PUT';
        $body = ['role_ids' => [[]]];
        $expected = 422;
        $expectedCode = 'VALIDATION_ERROR';
        break;
    case 'put-roles':
        $path = 'admin/v1/admins/' . $worker['id'] . '/roles';
        $method = 'PUT';
        $body = ['role_ids' => []];
        break;
    case 'permission-status':
        $permission = $management->savePermission($root, null, ['name' => 'Page', 'permission_key' => 'http.page', 'permission_type' => 1]);
        $path = 'admin/v1/permissions/' . $permission['id'] . '/status';
        $method = 'PUT';
        $body = ['enabled' => false];
        break;
    case 'route-id':
        $path = 'admin/v1/admins/' . $worker['id'];
        break;
    case 'me':
        break;
    default:
        throw new RuntimeException('Unknown HTTP case');
}
$request = $app->make('request', [], true);
$request->setMethod($method)->setPathinfo($path)->withServer([
    'REQUEST_METHOD' => $method, 'REQUEST_URI' => '/' . $path, 'SCRIPT_NAME' => '/index.php', 'REMOTE_ADDR' => '127.0.0.1',
])->withHeader(['content-type' => 'application/json', 'authorization' => $token === '' ? '' : 'Bearer ' . $token])
    ->withInput(json_encode($body, JSON_THROW_ON_ERROR));
if ($case === 'invalid-page') {
    $request->withGet(['per_page' => 101]);
}
if ($case === 'route-id') {
    $request->withGet(['id' => $root]); // query parameters cannot change the target route identifier
}
$app->instance('request', $request);
$response = $app->http->run($request);
check($response->getCode() === $expected, 'Admin HTTP status: ' . $case);
$content = $response->getContent();
$data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
check($data['code'] === $expectedCode, 'Admin HTTP code: ' . $case);
check(!str_contains($content, $password) && !str_contains($content, 'password_hash') && !str_contains($content, 'token_hash'), 'Sensitive response fields excluded');
if ($case === 'route-id') {
    check((int) $data['data']['admin']['id'] === (int) $worker['id'], 'Route ID wins over query ID');
}
if ($case === 'permission-status') {
    check(!$repository->find('permission', (int) $permission['id'])['enabled'], 'JSON false disables permission');
}
if ($case === 'me' || $case === 'login') {
    check($response->getHeader('Cache-Control') === 'no-store', 'Sensitive response cannot be cached');
}
$app->http->end($response);
if ($expected === 401 || $expected === 403) {
    $logs = '';
    if (is_dir($app->getRuntimePath())) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app->getRuntimePath(), FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'log') {
                $logs .= file_get_contents($file->getPathname());
            }
        }
    }
    check(str_contains($logs, 'admin_security_rejection'), 'Security rejection logged');
    check(!str_contains($logs, $password) && !str_contains($logs, $login['token']), 'Security log redaction');
}
echo 'PASS Admin HTTP ' . $case . "\n";
