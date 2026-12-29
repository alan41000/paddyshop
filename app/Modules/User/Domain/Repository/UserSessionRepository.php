<?php
declare(strict_types=1);

namespace app\Modules\User\Domain\Repository;

interface UserSessionRepository
{
    public function findByTokenHash(string $tokenHash): ?array;

    public function create(array $session): int;

    public function replaceIfActive(int $sessionId, string $tokenHash, int $now, int $replacementId): int;

    public function revokeCurrent(int $userId, int $sessionId, int $now, string $reason): int;

    public function revokeAll(int $userId, int $now, string $reason): int;

    public function listActive(int $userId, int $now): array;

    public function touchIfDue(int $sessionId, int $now, int $interval): void;
}
