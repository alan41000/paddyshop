<?php
declare(strict_types=1);

namespace app\Modules\User\Infrastructure\Security;

use app\Modules\User\Application\Contract\LoginRateLimiter;
use app\Shared\Exception\BusinessException;
use RuntimeException;

final class FileLoginRateLimiter implements LoginRateLimiter
{
    private const WINDOW_SECONDS = 900;
    private const MAX_FAILURES = 10;

    public function assertAllowed(string $username, string $ipAddress, int $now): void
    {
        foreach ($this->keys($username, $ipAddress) as $key) {
            $state = $this->read($key, $now);
            if ($state['count'] >= self::MAX_FAILURES) {
                throw new BusinessException('AUTH_RATE_LIMITED', 'Too many login attempts; try again later');
            }
        }
    }

    public function recordFailure(string $username, string $ipAddress, int $now): void
    {
        foreach ($this->keys($username, $ipAddress) as $key) {
            $this->mutate($key, $now, static function (array $state): array {
                $state['count']++;
                return $state;
            });
        }
    }

    public function clear(string $username, string $ipAddress): void
    {
        foreach ($this->keys($username, $ipAddress) as $key) {
            $this->mutate($key, time(), static function (array $state): array {
                $state['count'] = 0;
                return $state;
            });
        }
    }

    private function keys(string $username, string $ipAddress): array
    {
        $normalizedUsername = strtolower(trim($username));
        return ['ip:' . $ipAddress, 'account-ip:' . $normalizedUsername . ':' . $ipAddress];
    }

    private function read(string $key, int $now): array
    {
        return $this->mutate($key, $now, static fn (array $state): array => $state, false);
    }

    private function mutate(string $key, int $now, callable $change, bool $write = true): array
    {
        $directory = app()->getRuntimePath() . 'user-auth-attempts';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to initialize login attempt storage');
        }
        $path = $directory . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
        $handle = fopen($path, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Unable to access login attempt storage');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Unable to lock login attempt storage');
            }
            rewind($handle);
            $raw = stream_get_contents($handle);
            $state = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            if (!is_array($state) || !isset($state['started'], $state['count'])) {
                $state = ['started' => $now, 'count' => 0];
            }
            if ($now - (int) $state['started'] >= self::WINDOW_SECONDS || (int) $state['started'] > $now) {
                $state = ['started' => $now, 'count' => 0];
            }
            $state = $change($state);
            if ($write) {
                rewind($handle);
                $encoded = json_encode($state, JSON_THROW_ON_ERROR);
                if (!ftruncate($handle, 0) || fwrite($handle, $encoded) !== strlen($encoded) || !fflush($handle)) {
                    throw new RuntimeException('Unable to persist login attempt state');
                }
                @chmod($path, 0600);
            }
            flock($handle, LOCK_UN);
            return $state;
        } finally {
            fclose($handle);
        }
    }
}
