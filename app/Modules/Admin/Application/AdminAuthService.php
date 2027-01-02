<?php
declare(strict_types=1);

namespace app\Modules\Admin\Application;

use app\Modules\Admin\Domain\AdminPolicy;
use app\Modules\Admin\Domain\Repository\AdminRepository;
use app\Modules\Admin\Application\Contract\LoginRateLimiter;
use app\Shared\Exception\BusinessException;

final class AdminAuthService
{
    private static ?string $dummyHash = null;

    public function __construct(
        private readonly AdminRepository $repository,
        private readonly AdminAccessService $access,
        private readonly LoginRateLimiter $limiter,
    ) {
    }

    public function login(string $username, string $password, string $ip, array $client): array
    {
        $username = strtolower(trim($username));
        $this->limiter->assertAllowed($username, $ip, time());
        $admin = $this->repository->findBy('admin', 'username', $username);
        self::$dummyHash ??= password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $valid = strlen($password) <= 72 && password_verify($password, $admin['password_hash'] ?? self::$dummyHash);
        if ($admin === null || !$valid || (int) $admin['status'] !== AdminPolicy::ACTIVE) {
            $this->limiter->recordFailure($username, $ip, time());
            throw new BusinessException('ADMIN_INVALID_CREDENTIALS', 'Username or password is incorrect');
        }
        $result = $this->repository->transaction(function () use ($admin, $password, $ip, $client): array {
            $current = $this->repository->find('admin', (int) $admin['id'], true);
            // Serialize login against password changes and disable/delete.
            if ($current === null || (int) $current['status'] !== AdminPolicy::ACTIVE || !hash_equals($current['password_hash'], $admin['password_hash'])) {
                throw new BusinessException('ADMIN_INVALID_CREDENTIALS', 'Username or password is incorrect');
            }
            $changes = ['last_login_time' => time(), 'last_login_ip' => $ip];
            if (password_needs_rehash($current['password_hash'], PASSWORD_DEFAULT)) {
                $changes['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            }
            $this->repository->update('admin', (int) $admin['id'], $changes);
            return $this->issue((int) $admin['id'], $ip, $client);
        });
        $this->limiter->clear($username, $ip);
        return $result;
    }

    public function authenticate(string $token): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/D', $token)) {
            $this->invalid();
        }
        $session = $this->repository->findBy('session', 'token_hash', hash('sha256', $token));
        if ($session === null || $session['revoked_time'] !== null || (int) $session['expires_time'] <= time()) {
            $this->invalid();
        }
        $admin = $this->repository->find('admin', (int) $session['admin_user_id']);
        if ($admin === null || (int) $admin['status'] !== AdminPolicy::ACTIVE) {
            $this->invalid();
        }
        if ((int) ($session['last_used_time'] ?? 0) < time() - 60) {
            $this->repository->update('session', (int) $session['id'], ['last_used_time' => time()]);
        }
        return ['admin_id' => (int) $admin['id'], 'session_id' => (int) $session['id']];
    }

    public function refresh(string $token, string $ip, array $client): array
    {
        $identity = $this->authenticate($token);
        return $this->repository->transaction(function () use ($identity, $token, $ip, $client): array {
            $admin = $this->repository->find('admin', $identity['admin_id'], true);
            if ($admin === null || (int) $admin['status'] !== AdminPolicy::ACTIVE) {
                $this->invalid();
            }
            $session = $this->repository->find('session', $identity['session_id'], true);
            $now = time();
            if ($session === null || $session['revoked_time'] !== null || (int) $session['expires_time'] <= $now) {
                $this->invalid();
            }
            $metadata = array_intersect_key($session, array_flip(['client_type', 'device_id', 'device_name']));
            $result = $this->issue($identity['admin_id'], $ip, array_merge($metadata, $client));
            if (!$this->repository->replaceSession($identity['session_id'], hash('sha256', $token), $now, $result['session_id'])) {
                $this->invalid(); // transaction rolls back the replacement session
            }
            return $result;
        });
    }

    public function logout(array $identity, bool $all = false): int
    {
        return $this->repository->transaction(function () use ($identity, $all): int {
            $this->repository->find('admin', $identity['admin_id'], true);
            return $this->repository->revokeSessions($identity['admin_id'], time(), $all ? 'logout_all' : 'logout', $all ? null : $identity['session_id']);
        });
    }

    public function profile(int $adminId): array
    {
        $access = $this->access->snapshot($adminId);
        return ['admin' => AdminPolicy::publicAdmin($this->repository->find('admin', $adminId) ?? []), 'access' => $access];
    }

    public function sessions(int $adminId): array
    {
        return $this->repository->sessions($adminId, time());
    }

    public function revokeSession(int $adminId, int $sessionId): void
    {
        $this->repository->transaction(function () use ($adminId, $sessionId): void {
            $this->repository->find('admin', $adminId, true);
            if ($this->repository->revokeSessions($adminId, time(), 'revoked_by_admin', $sessionId) !== 1) {
                throw new BusinessException('ADMIN_NOT_FOUND', 'Resource not found');
            }
        });
    }

    public function changeOwnPassword(int $adminId, string $current, string $password, string $confirmation): void
    {
        if (!hash_equals($password, $confirmation)) {
            throw new BusinessException('ADMIN_INPUT_INVALID', 'Password confirmation does not match');
        }
        $hash = AdminPolicy::password($password);
        $this->repository->transaction(function () use ($adminId, $current, $hash): void {
            $admin = $this->repository->find('admin', $adminId, true);
            if ($admin === null || (int) $admin['status'] !== AdminPolicy::ACTIVE || !password_verify($current, $admin['password_hash'])) {
                throw new BusinessException('ADMIN_FORBIDDEN', 'Current password is incorrect');
            }
            $this->repository->update('admin', $adminId, ['password_hash' => $hash]);
            $this->repository->revokeSessions($adminId, time(), 'password_changed');
        });
    }

    private function issue(int $adminId, string $ip, array $client): array
    {
        $token = AdminPolicy::token();
        $now = time();
        $id = $this->repository->create('session', [
            'admin_user_id' => $adminId, 'token_hash' => hash('sha256', $token),
            'client_type' => $client['client_type'] ?? null,
            'device_id' => $client['device_id'] ?? null, 'device_name' => $client['device_name'] ?? null,
            'ip_address' => $ip, 'user_agent' => $client['user_agent'] ?? null,
            'issued_time' => $now, 'expires_time' => $now + AdminPolicy::SESSION_SECONDS,
            'last_used_time' => $now, 'revoked_time' => null,
        ]);
        return ['token' => $token, 'token_type' => 'Bearer', 'expires_in' => AdminPolicy::SESSION_SECONDS, 'session_id' => $id] + $this->profile($adminId);
    }

    private function invalid(): never
    {
        throw new BusinessException('ADMIN_SESSION_INVALID', 'Authentication required');
    }
}
