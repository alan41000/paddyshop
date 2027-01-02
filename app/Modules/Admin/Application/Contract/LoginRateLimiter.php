<?php
declare(strict_types=1);

namespace app\Modules\Admin\Application\Contract;

interface LoginRateLimiter
{
    public function assertAllowed(string $username, string $ipAddress, int $now): void;

    public function recordFailure(string $username, string $ipAddress, int $now): void;

    public function clear(string $username, string $ipAddress): void;
}
