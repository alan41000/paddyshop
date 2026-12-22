<?php
declare(strict_types=1);

$failed = 0;
foreach (['app', 'config', 'route', 'tests'] as $directory) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/' . $directory));
    foreach ($files as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            passthru(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()), $status);
            $failed += (int) ($status !== 0);
        }
    }
}
exit($failed === 0 ? 0 : 1);
