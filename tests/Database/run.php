<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$app = testApp();
$driver = $app->env->get('DB_TEST_DRIVER', '');
if (
    !in_array($driver, ['mysql', 'pgsql'], true)
    || !$app->env->get('DB_TEST_NAME') || !$app->env->get('DB_TEST_USER')
) {
    fwrite(STDERR, "NOT RUN: configure explicit DB_TEST_DRIVER/NAME/USER and isolated credentials.\n");
    exit(2);
}
$config = $app->config->get('database.connections.' . $driver);
foreach (['HOST' => 'hostname', 'PORT' => 'hostport', 'NAME' => 'database', 'USER' => 'username', 'PASS' => 'password'] as $env => $key) {
    $config[$key] = $app->env->get('DB_TEST_' . $env, match ($env) {
        'HOST' => '127.0.0.1', 'PORT' => $driver === 'mysql' ? '3306' : '5432', default => '',
    });
}
$config['prefix'] = '';
$config['charset'] = $driver === 'mysql' ? 'utf8mb4' : 'utf8';
$connection = null;
$created = false;
$exitCode = 0;
$table = 'foundation_probe_' . bin2hex(random_bytes(6));
try {
    $connection = $app->db->connect($config, true);
    $version = $connection->query('SELECT VERSION() AS version')[0]['version'];
    echo 'CONNECTED ' . $driver . ' ' . $version . "\n";
    // Technical fixture only. No auto-increment, timestamps, money or business schema policy.
    $connection->execute('CREATE TEMPORARY TABLE ' . $table
        . ' (probe_key VARCHAR(32) NOT NULL PRIMARY KEY, label VARCHAR(32) NOT NULL UNIQUE, ordinal INTEGER NOT NULL)'
        . ($driver === 'mysql' ? ' ENGINE=InnoDB' : ''));
    $created = true;
    if ($driver === 'pgsql') {
        // ORM metadata defaults to public; a temporary table lives in pg_temp_N.
        $schema = $connection->query('SELECT nspname FROM pg_namespace WHERE oid = pg_my_temp_schema()')[0]['nspname'];
        check((bool) preg_match('/^pg_temp_[0-9]+$/D', $schema), 'temporary schema name');
        $table = $schema . '.' . $table;
    }
    $connection->table($table)->insertAll([
        ['probe_key' => 'a', 'label' => 'alpha', 'ordinal' => 1],
        ['probe_key' => 'b', 'label' => 'beta', 'ordinal' => 2],
    ]);
    check($connection->table($table)->count() === 2, 'insert/count');
    check($connection->table($table)->where('probe_key', 'a')->value('label') === 'alpha', 'read');
    $connection->table($table)->where('probe_key', 'a')->update(['label' => 'updated']);
    check($connection->table($table)->where('probe_key', 'a')->value('label') === 'updated', 'update');
    $page = $connection->table($table)->order('ordinal')->order('probe_key')->page(2, 1)->select()->toArray();
    check(count($page) === 1 && $page[0]['probe_key'] === 'b', 'stable pagination');
    $connection->startTrans();
    try {
        $connection->table($table)->insert(['probe_key' => 'c', 'label' => 'rollback', 'ordinal' => 3]);
    } finally {
        $connection->rollback();
    }
    check($connection->table($table)->where('probe_key', 'c')->count() === 0, 'rollback');
    $connection->transaction(function () use ($connection, $table) {
        $connection->table($table)->insert(['probe_key' => 'd', 'label' => 'commit', 'ordinal' => 4]);
    });
    check($connection->table($table)->where('probe_key', 'd')->count() === 1, 'commit');
    $duplicateRejected = false;
    try {
        $connection->table($table)->insert(['probe_key' => 'e', 'label' => 'beta', 'ordinal' => 5]);
    } catch (\think\db\exception\PDOException $e) {
        $duplicateRejected = true;
    }
    check($duplicateRejected, 'unique constraint');
    check($connection->table($table)->count() === 3, 'duplicate insert atomicity');
    $connection->table($table)->where('probe_key', 'b')->delete();
    check($connection->table($table)->where('probe_key', 'b')->count() === 0, 'delete');
    $connection->execute('DROP TABLE ' . $table);
    $created = false;
    echo "PASS temporary schema up/down, CRUD, pagination, unique, commit/rollback\n";
    echo "NOT COVERED: production Migration runner, NULL/collation/JSON/time/ID semantics.\n";
} catch (Throwable $e) {
    // Do not print connection exceptions: their messages may contain credentials or SQL.
    fwrite(STDERR, 'FAIL database probe: ' . get_class($e) . " (inspect controlled diagnostics)\n");
    $exitCode = 1;
} finally {
    if ($created && $connection !== null) {
        try {
            $connection->execute('DROP TABLE IF EXISTS ' . $table);
        } catch (Throwable $cleanupError) {
            fwrite(STDERR, "FAIL temporary table cleanup; connection close will discard it.\n");
            $exitCode = 1;
        }
    }
}
exit($exitCode);
