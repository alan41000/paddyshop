<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use app\Shared\Http\ApiResponse;

$app = testApp();
$loader = require dirname(__DIR__, 2) . '/vendor/autoload.php';
check($loader->getPrefixesPsr4()['app\\'][0] === dirname(__DIR__, 2) . '/app', 'app PSR-4 root');
$loader->addPsr4('app\\Modules\\FoundationProbe\\', dirname(__DIR__) . '/Fixtures/Module');
check((new app\Modules\FoundationProbe\Probe())->value() === 'autoload-ok', 'module namespace fixture');
check(ApiResponse::success(['a' => 1])->getData()['data'] === ['a' => 1], 'success data');
check(ApiResponse::page([], 0, 1, 20)->getData()['data']['pagination']['total'] === 0, 'empty page');
try {
    ApiResponse::page([], 0, 0, 20);
    throw new RuntimeException('invalid page accepted');
} catch (InvalidArgumentException $expected) {
}
foreach (['mysql', 'pgsql'] as $driver) {
    check($app->config->get('database.connections.' . $driver . '.type') === $driver, 'driver configuration');
}
echo "PASS foundation unit/config/autoload\n";
