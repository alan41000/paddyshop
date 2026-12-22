<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

function check(bool $condition, string $description): void
{
    if (!$condition) {
        throw new RuntimeException($description);
    }
}

function testApp(): think\App
{
    $app = new think\App(dirname(__DIR__) . DIRECTORY_SEPARATOR);
    $app->setRuntimePath(dirname(__DIR__) . '/runtime/tests/' . bin2hex(random_bytes(6)) . '/');
    $app->initialize();
    return $app;
}
