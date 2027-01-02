<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Fixtures/admin_scenarios.php';

use app\Modules\Admin\Application\AdminAccessService;
use app\Modules\Admin\Application\AdminAuthService;
use app\Modules\Admin\Application\Contract\LoginRateLimiter;
use app\Modules\Admin\Infrastructure\Persistence\ThinkPhpAdminRepository;
use app\Shared\Exception\BusinessException;

$app = testApp();
$driver = $app->env->get('DB_TEST_DRIVER', '');
$database = (string) $app->env->get('DB_TEST_NAME', '');
if (!in_array($driver, ['mysql', 'pgsql'], true) || $database === '' || !$app->env->get('DB_TEST_USER')
    || (string) $app->env->get('DB_TEST_ADMIN_ALLOW_DDL', '') !== '1'
    || $database === (string) $app->env->get('DB_NAME', '')) {
    fwrite(STDERR, "NOT RUN: isolated DB_TEST_* database (different from DB_NAME) and DB_TEST_ADMIN_ALLOW_DDL=1 required.\n");
    exit(2);
}
$worker = ($argv[1] ?? '') === '--refresh-worker';
$prefix = $worker ? ($argv[2] ?? '') : 'admtest_' . bin2hex(random_bytes(6)) . '_';
if (!preg_match('/^admtest_[a-f0-9]{12}_$/D', $prefix)) {
    exit(2);
}
$config = $app->config->get('database.connections.' . $driver);
foreach (['HOST' => 'hostname', 'PORT' => 'hostport', 'NAME' => 'database', 'USER' => 'username', 'PASS' => 'password'] as $env => $key) {
    $config[$key] = $app->env->get('DB_TEST_' . $env, match ($env) {
        'HOST' => '127.0.0.1', 'PORT' => $driver === 'mysql' ? '3306' : '5432', default => '',
    });
}
$config['prefix'] = $prefix;
$config['charset'] = $driver === 'mysql' ? 'utf8mb4' : 'utf8';
$app->db->setConfig(['default' => 'admin_test', 'connections' => ['admin_test' => $config]]);
$repository = new ThinkPhpAdminRepository();

if ($worker) {
    // Credentials come from DB_TEST_*; the token travels over stdin, never process arguments.
    $limiter = new class implements LoginRateLimiter {
        public function assertAllowed(string $username, string $ipAddress, int $now): void {}
        public function recordFailure(string $username, string $ipAddress, int $now): void {}
        public function clear(string $username, string $ipAddress): void {}
    };
    try {
        $payload = json_decode((string) fgets(STDIN), true, 512, JSON_THROW_ON_ERROR);
        $auth = new AdminAuthService($repository, new AdminAccessService($repository), $limiter);
        $auth->authenticate($payload['token']);
        fwrite(STDOUT, "READY\n");
        fflush(STDOUT);
        if (trim((string) fgets(STDIN)) !== 'GO') {
            exit(1);
        }
        try {
            $auth->refresh($payload['token'], '127.0.0.1', []);
            fwrite(STDOUT, "ISSUED\n");
        } catch (BusinessException $error) {
            if ($error->errorCode() !== 'ADMIN_SESSION_INVALID') {
                throw $error;
            }
            fwrite(STDOUT, "REJECTED\n");
        }
        exit(0);
    } catch (Throwable) {
        fwrite(STDOUT, "ERROR\n");
        exit(1);
    }
}

$connection = null;
$created = [];
$workers = [];
$exitCode = 0;
try {
    $connection = $app->db->connect();
    echo 'CONNECTED ' . $driver . ' ' . $connection->query('SELECT VERSION() AS version')[0]['version'] . "\n";
    $tables = ['admin_user', 'admin_role', 'admin_permission', 'admin_user_role', 'admin_role_permission', 'admin_session'];
    $sql = file_get_contents(dirname(__DIR__, 2) . '/database/' . ($driver === 'mysql' ? 'mysql' : 'postgresql') . '/paddyshop_v2.sql');
    foreach ($tables as $table) {
        check((bool) preg_match('/^CREATE TABLE ' . $table . ' [^\r\n]*;\r?$/m', $sql, $match), 'Find existing SQL fixture: ' . $table);
        $statement = preg_replace_callback('/\b(admin_user_role|admin_role_permission|admin_session|admin_permission|admin_role|admin_user)\b/', static fn (array $item): string => $prefix . $item[1], trim($match[0]));
        $statement = preg_replace_callback('/\b(CONSTRAINT|UNIQUE KEY|KEY)\s+([a-z][a-z0-9_]*)/i', static fn (array $item): string => $item[1] . ' ' . $prefix . $item[2], $statement);
        // Only random-prefixed copies in the explicitly isolated test database are created.
        $connection->execute($statement);
        $created[] = $prefix . $table;
    }
    [$auth, $management, $access, $root, $password] = adminScenarios($repository);
    echo "PASS Admin ORM CRUD, RBAC, nullable fields, cascades, transaction and session scenarios\n";
    if (!function_exists('proc_open')) {
        fwrite(STDERR, "NOT RUN: concurrent refresh requires proc_open.\n");
        $exitCode = 2;
    } else {
        $login = $auth->login('initial_admin', $password, '127.0.0.1', []);
        $sessionCount = count($repository->all('session'));
        for ($i = 0; $i < 2; $i++) {
            $process = proc_open([PHP_BINARY, __FILE__, '--refresh-worker', $prefix], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            check(is_resource($process), 'Start independent refresh process');
            stream_set_timeout($pipes[1], 20);
            $workers[] = ['process' => $process, 'pipes' => $pipes];
            fwrite($pipes[0], json_encode(['token' => $login['token']], JSON_THROW_ON_ERROR) . "\n");
            fflush($pipes[0]);
        }
        foreach ($workers as $entry) {
            check(trim((string) fgets($entry['pipes'][1])) === 'READY', 'Both processes authenticated before release');
        }
        foreach ($workers as $entry) {
            fwrite($entry['pipes'][0], "GO\n");
            fflush($entry['pipes'][0]);
        }
        $results = [];
        foreach ($workers as $entry) {
            $results[] = trim((string) fgets($entry['pipes'][1]));
        }
        sort($results);
        check($results === ['ISSUED', 'REJECTED'], 'Exactly one concurrent refresh wins');
        check(count($repository->all('session')) === $sessionCount + 1, 'No orphan replacement session from losing refresh');
        check(count($repository->sessions($root, time())) === 1, 'Exactly one active replacement session');
        echo "PASS independent-process concurrent refresh and replay rejection\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL Admin database suite: ' . get_class($error) . " (no exception message or credentials printed)\n");
    $exitCode = 1;
} finally {
    foreach ($workers as $entry) {
        foreach ($entry['pipes'] as $pipe) {
            fclose($pipe);
        }
        $status = proc_get_status($entry['process']);
        if ($status['running']) {
            proc_terminate($entry['process']);
        }
        proc_close($entry['process']);
    }
    foreach (array_reverse($created) as $table) {
        try {
            $connection->execute('DROP TABLE ' . $table);
        } catch (Throwable) {
            fwrite(STDERR, 'FAIL cleanup of isolated fixture ' . $table . "\n");
            $exitCode = 1;
        }
    }
}
exit($exitCode);
