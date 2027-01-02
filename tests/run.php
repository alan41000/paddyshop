<?php
declare(strict_types=1);

// Independent processes prevent container, request and facade state leaking between cases.
$cases = [
    ['Unit/foundation.php'],
    ['Unit/user_auth.php'],
    ['Unit/user_addresses.php'],
    ['Unit/admin.php'],
    ['Integration/admin_http.php'],
    ['Integration/admin_http.php', 'me'],
    ['Integration/admin_http.php', 'bad-login'],
    ['Integration/admin_http.php', 'anonymous'],
    ['Integration/admin_http.php', 'consumer-token'],
    ['Integration/admin_http.php', 'forbidden'],
    ['Integration/admin_http.php', 'undeclared'],
    ['Integration/admin_http.php', 'suffix'],
    ['Integration/admin_http.php', 'invalid-page'],
    ['Integration/admin_http.php', 'assign-invalid'],
    ['Integration/admin_http.php', 'put-roles'],
    ['Integration/admin_http.php', 'permission-status'],
    ['Integration/admin_http.php', 'route-id'],
    ['Integration/http.php', ''],
    ['Integration/http.php', 'health'],
    ['Integration/http.php', 'foundation-probe/module'],
    ['Integration/http.php', 'think'],
    ['Integration/http.php', 'hello/Test'],
    ['Integration/http.php', 'foundation-probe/valid'],
    ['Integration/http.php', 'foundation-probe/invalid'],
    ['Integration/http.php', 'foundation-probe/business'],
    ['Integration/http.php', 'foundation-probe/invalid-credentials'],
    ['Integration/http.php', 'foundation-probe/invalid-session'],
    ['Integration/http.php', 'foundation-probe/missing-session'],
    ['Integration/http.php', 'foundation-probe/rate-limited'],
    ['Integration/http.php', 'foundation-probe/auth'],
    ['Integration/http.php', 'foundation-probe/forbidden'],
    ['Integration/http.php', 'foundation-probe/missing'],
    ['Integration/http.php', 'foundation-probe/system'],
    ['Integration/http.php', 'foundation-probe/database'],
    ['Integration/http.php', 'foundation-probe/response'],
    ['Integration/http.php', 'foundation-nonexistent-controller/index'],
];
$failed = 0;
foreach ($cases as $case) {
    $file = array_shift($case);
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/' . $file);
    foreach ($case as $argument) {
        $command .= ' ' . escapeshellarg($argument);
    }
    passthru($command, $status);
    $failed += (int) ($status !== 0);
}
echo count($cases) . ' cases, ' . $failed . " failed\n";
exit($failed === 0 ? 0 : 1);
