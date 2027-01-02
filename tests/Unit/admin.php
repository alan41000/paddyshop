<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Fixtures/MemoryAdminRepository.php';
require dirname(__DIR__) . '/Fixtures/admin_scenarios.php';

use app\Modules\Admin\Presentation\Http\AdminInput;

testApp();
$repository = new tests\Fixtures\MemoryAdminRepository();
[$auth, $management, $access, $root, $password] = adminScenarios($repository);
$login = $auth->login('initial_admin', $password, '127.0.0.1', []);
$before = $repository->data;
$repository->loseRefresh = true;
adminRejected(fn () => $auth->refresh($login['token'], '127.0.0.1', []), 'ADMIN_SESSION_INVALID');
check($repository->data === $before, 'Losing refresh CAS rolls back new session');
$repository->loseRefresh = false;
check($auth->authenticate($login['token'])['admin_id'] === $root, 'CAS rollback leaves original session intact');
foreach ([fn () => AdminInput::ids([[]]), fn () => AdminInput::ids(['9223372036854775808']),
    fn () => AdminInput::ids([0]), fn () => AdminInput::ids(['1.5']),
    fn () => AdminInput::pagination(['per_page' => 101]), fn () => AdminInput::role(['enabled' => 'false'], false),
    fn () => AdminInput::account(['username' => []], false), fn () => AdminInput::role(['name' => null], false)] as $invalid) {
    try {
        $invalid();
        throw new RuntimeException('Expected validation failure');
    } catch (think\exception\ValidateException) {
    }
}
check(AdminInput::ids([]) === [], 'Empty batch explicitly clears grants');
check(AdminInput::ids([1, '1', 2]) === [1, 2], 'Association IDs normalized and deduplicated');
$limiter = new app\Modules\Admin\Infrastructure\Security\FileLoginRateLimiter();
$now = time();
for ($i = 0; $i < 10; $i++) {
    $limiter->assertAllowed('rate_admin', '127.0.0.9', $now);
    $limiter->recordFailure('rate_admin', '127.0.0.9', $now);
}
adminRejected(fn () => $limiter->assertAllowed('rate_admin', '127.0.0.9', $now), 'ADMIN_RATE_LIMITED');
$limiter->clear('rate_admin', '127.0.0.9');
adminRejected(fn () => $limiter->assertAllowed('rate_admin', '127.0.0.9', $now), 'ADMIN_RATE_LIMITED');
$limiter->assertAllowed('rate_admin', '127.0.0.9', $now + 901);
echo "PASS Admin authentication, RBAC, account management, menu filtering, input and simulated CAS rollback scenarios\n";
