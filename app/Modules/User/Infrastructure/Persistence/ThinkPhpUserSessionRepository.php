<?php
declare(strict_types=1);

namespace app\Modules\User\Infrastructure\Persistence;

use app\Modules\User\Domain\Repository\UserSessionRepository;
use app\Modules\User\Infrastructure\Persistence\Model\UserSessionModel;

final class ThinkPhpUserSessionRepository implements UserSessionRepository
{
    private const PUBLIC_FIELDS = 'id,user_id,client_type,device_id,device_name,ip_address,user_agent,issued_time,expires_time,revoked_time,revocation_reason,last_used_time,replaced_by_session_id,created_time,updated_time';

    public function findByTokenHash(string $tokenHash): ?array
    {
        $session = UserSessionModel::where('token_hash', $tokenHash)->field('id,user_id,token_hash,client_type,device_id,device_name,expires_time,revoked_time')->find();
        return $session === null || $session->isEmpty() ? null : $session->toArray();
    }

    public function create(array $session): int
    {
        $model = UserSessionModel::create($session);
        return (int) $model->getData('id');
    }

    public function replaceIfActive(int $sessionId, string $tokenHash, int $now, int $replacementId): int
    {
        return UserSessionModel::where('id', $sessionId)
            ->where('token_hash', $tokenHash)
            ->whereNull('revoked_time')
            ->where('expires_time', '>', $now)
            ->update([
                'revoked_time' => $now,
                'revocation_reason' => 'rotated',
                'replaced_by_session_id' => $replacementId,
                'updated_time' => $now,
            ]);
    }

    public function revokeCurrent(int $userId, int $sessionId, int $now, string $reason): int
    {
        return UserSessionModel::where('user_id', $userId)
            ->where('id', $sessionId)
            ->whereNull('revoked_time')
            ->where('expires_time', '>', $now)
            ->update(['revoked_time' => $now, 'revocation_reason' => $reason, 'updated_time' => $now]);
    }

    public function revokeAll(int $userId, int $now, string $reason): int
    {
        return UserSessionModel::where('user_id', $userId)
            ->whereNull('revoked_time')
            ->where('expires_time', '>', $now)
            ->update(['revoked_time' => $now, 'revocation_reason' => $reason, 'updated_time' => $now]);
    }

    public function listActive(int $userId, int $now): array
    {
        return UserSessionModel::where('user_id', $userId)
            ->whereNull('revoked_time')
            ->where('expires_time', '>', $now)
            ->field(self::PUBLIC_FIELDS)
            ->order('issued_time', 'desc')
            ->order('id', 'desc')
            ->select()
            ->toArray();
    }

    public function touchIfDue(int $sessionId, int $now, int $interval): void
    {
        UserSessionModel::where('id', $sessionId)
            ->whereNull('revoked_time')
            ->where('expires_time', '>', $now)
            ->where(function ($query) use ($now, $interval): void {
                $query->whereNull('last_used_time')->whereOr('last_used_time', '<', $now - $interval);
            })
            ->update(['last_used_time' => $now, 'updated_time' => $now]);
    }
}
