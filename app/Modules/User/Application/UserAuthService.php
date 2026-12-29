<?php
declare(strict_types=1);

namespace app\Modules\User\Application;

use app\Modules\User\Application\Contract\LoginRateLimiter;
use app\Modules\User\Application\Contract\UnitOfWork;
use app\Modules\User\Domain\SessionPolicy;
use app\Modules\User\Domain\Repository\UserAccountRepository;
use app\Modules\User\Domain\Repository\UserSessionRepository;
use app\Modules\User\Domain\UserStatus;
use app\Shared\Exception\BusinessException;
use think\db\exception\PDOException as ThinkPdoException;

final class UserAuthService
{
    private static ?string $dummyPasswordHash = null;

    public function __construct(
        private readonly UserAccountRepository $users,
        private readonly UserSessionRepository $sessions,
        private readonly UnitOfWork $unitOfWork,
        private readonly LoginRateLimiter $rateLimiter,
    ) {
    }

    public function register(string $username, string $password): array
    {
        $username = $this->normalizeUsername($username);
        $this->assertCredentials($username, $password);
        if ($this->users->findByUsername($username) !== null) {
            throw new BusinessException('ACCOUNT_CONFLICT', 'Username is unavailable');
        }

        try {
            $userId = $this->users->create([
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'status' => UserStatus::ACTIVE,
                'gender' => 0,
            ]);
        } catch (ThinkPdoException $exception) {
            $sqlState = $exception->getData()['PDO Error Info']['SQLSTATE'] ?? '';
            if (in_array((string) $sqlState, ['23000', '23505'], true)) {
                throw new BusinessException('ACCOUNT_CONFLICT', 'Username is unavailable');
            }
            throw $exception;
        }

        return $this->publicUser($this->users->findById($userId) ?? throw new \RuntimeException('Created user is unavailable'));
    }

    public function login(string $username, string $password, string $ipAddress, array $client): array
    {
        $username = $this->normalizeUsername($username);
        $now = time();
        $this->rateLimiter->assertAllowed($username, $ipAddress, $now);

        $user = $this->users->findByUsername($username);
        $hash = $user['password_hash'] ?? $this->dummyHash();
        $passwordMatches = password_verify($password, $hash);
        if ($user === null || !$passwordMatches || (int) $user['status'] !== UserStatus::ACTIVE || ($user['deleted_time'] ?? null) !== null) {
            $this->rateLimiter->recordFailure($username, $ipAddress, $now);
            throw new BusinessException('INVALID_CREDENTIALS', 'Username or password is incorrect');
        }

        $token = SessionPolicy::issueToken();
        $this->rateLimiter->clear($username, $ipAddress);
        $sessionId = $this->unitOfWork->run(function () use ($user, $token, $ipAddress, $client, $now): int {
            $this->users->update((int) $user['id'], [
                'last_login_time' => $now,
                'last_login_ip' => $ipAddress,
            ]);
            return $this->sessions->create($this->sessionData((int) $user['id'], $token, $ipAddress, $client, $now));
        });

        $updatedUser = $this->users->findById((int) $user['id']) ?? $user;
        return $this->issuedSession($token, $sessionId, $updatedUser);
    }

    public function authenticate(string $token): array
    {
        if ($token === '' || strlen($token) > 128) {
            throw new BusinessException('SESSION_INVALID', 'Authentication required');
        }
        $tokenHash = SessionPolicy::tokenHash($token);
        $session = $this->sessions->findByTokenHash($tokenHash);
        $now = time();
        if (
            $session === null
            || !hash_equals((string) $session['token_hash'], $tokenHash)
            || $session['revoked_time'] !== null
            || (int) $session['expires_time'] <= $now
        ) {
            throw new BusinessException('SESSION_INVALID', 'Authentication required');
        }

        $user = $this->users->findById((int) $session['user_id']);
        if ($user === null || (int) $user['status'] !== UserStatus::ACTIVE || ($user['deleted_time'] ?? null) !== null) {
            throw new BusinessException('SESSION_INVALID', 'Authentication required');
        }
        $this->sessions->touchIfDue((int) $session['id'], $now, SessionPolicy::LAST_USED_UPDATE_INTERVAL);

        return [
            'user_id' => (int) $user['id'],
            'session_id' => (int) $session['id'],
            'client_type' => $session['client_type'],
            'device_id' => $session['device_id'],
            'device_name' => $session['device_name'],
            'user' => $this->publicUser($user),
        ];
    }

    public function refresh(array $identity, string $token, string $ipAddress, array $client): array
    {
        $now = time();
        $newToken = SessionPolicy::issueToken();
        $client = array_merge([
            'client_type' => $identity['client_type'] ?? null,
            'device_id' => $identity['device_id'] ?? null,
            'device_name' => $identity['device_name'] ?? null,
        ], $client);
        $newSessionId = $this->unitOfWork->run(function () use ($identity, $token, $newToken, $ipAddress, $client, $now): int {
            $user = $this->users->findById((int) $identity['user_id']);
            if ($user === null || (int) $user['status'] !== UserStatus::ACTIVE || ($user['deleted_time'] ?? null) !== null) {
                throw new BusinessException('SESSION_INVALID', 'Authentication required');
            }

            $current = $this->sessions->findByTokenHash(SessionPolicy::tokenHash($token));
            if (
                $current === null
                || (int) $current['id'] !== (int) $identity['session_id']
                || (int) $current['user_id'] !== (int) $identity['user_id']
                || $current['revoked_time'] !== null
                || (int) $current['expires_time'] <= $now
            ) {
                throw new BusinessException('SESSION_INVALID', 'Authentication required');
            }

            $newId = $this->sessions->create($this->sessionData((int) $identity['user_id'], $newToken, $ipAddress, $client, $now));
            $replaced = $this->sessions->replaceIfActive(
                (int) $identity['session_id'],
                SessionPolicy::tokenHash($token),
                $now,
                $newId,
            );
            if ($replaced !== 1) {
                throw new BusinessException('SESSION_INVALID', 'Authentication required');
            }
            return $newId;
        });

        $user = $this->users->findById((int) $identity['user_id']) ?? throw new BusinessException('SESSION_INVALID', 'Authentication required');
        return $this->issuedSession($newToken, $newSessionId, $user);
    }

    public function logout(array $identity): void
    {
        $this->sessions->revokeCurrent((int) $identity['user_id'], (int) $identity['session_id'], time(), 'logout');
    }

    public function logoutAll(int $userId): int
    {
        return $this->sessions->revokeAll($userId, time(), 'logout_all');
    }

    public function profile(int $userId): array
    {
        $user = $this->users->findById($userId);
        if ($user === null || ($user['deleted_time'] ?? null) !== null) {
            throw new BusinessException('SESSION_INVALID', 'Authentication required');
        }
        return $this->publicUser($user);
    }

    public function updateProfile(int $userId, array $changes): array
    {
        $this->users->update($userId, $changes);
        return $this->profile($userId);
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword, string $confirmation): void
    {
        $this->assertCredentials('password-change', $newPassword);
        if (!hash_equals($newPassword, $confirmation)) {
            throw new BusinessException('PASSWORD_CONFIRMATION_MISMATCH', 'Password confirmation does not match');
        }
        $user = $this->users->findById($userId);
        if ($user === null || !password_verify($currentPassword, (string) ($user['password_hash'] ?? ''))) {
            throw new BusinessException('CURRENT_PASSWORD_INVALID', 'Current password is incorrect');
        }
        $this->unitOfWork->run(function () use ($userId, $newPassword): void {
            $this->users->update($userId, [
                'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            ]);
            $this->sessions->revokeAll($userId, time(), 'password_changed');
        });
    }

    public function sessions(int $userId): array
    {
        return $this->sessions->listActive($userId, time());
    }

    public function revokeSession(int $userId, int $sessionId): bool
    {
        return $this->sessions->revokeCurrent($userId, $sessionId, time(), 'revoked_by_user') === 1;
    }

    private function sessionData(int $userId, string $token, string $ipAddress, array $client, int $now): array
    {
        return [
            'user_id' => $userId,
            'token_hash' => SessionPolicy::tokenHash($token),
            'client_type' => $client['client_type'] ?? null,
            'device_id' => $client['device_id'] ?? null,
            'device_name' => $client['device_name'] ?? null,
            'ip_address' => $ipAddress,
            'user_agent' => $client['user_agent'] ?? null,
            'issued_time' => $now,
            'expires_time' => $now + SessionPolicy::LIFETIME_SECONDS,
            'last_used_time' => $now,
        ];
    }

    private function issuedSession(string $token, int $sessionId, array $user): array
    {
        return [
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => SessionPolicy::LIFETIME_SECONDS,
            'session_id' => $sessionId,
            'user' => $this->publicUser($user),
        ];
    }

    private function publicUser(array $user): array
    {
        return array_intersect_key($user, array_flip([
            'id', 'username', 'mobile', 'email', 'status', 'nickname', 'avatar_url',
            'gender', 'birthday_time', 'created_time', 'last_login_time',
        ]));
    }

    private function assertCredentials(string $username, string $password): void
    {
        if ($username === '' || mb_strlen($username, 'UTF-8') > 100 || strlen($password) < 8 || strlen($password) > 72) {
            throw new BusinessException('INVALID_CREDENTIALS', 'Credentials are invalid');
        }
    }

    private function normalizeUsername(string $username): string
    {
        $username = trim($username);
        return function_exists('mb_strtolower') ? mb_strtolower($username, 'UTF-8') : strtolower($username);
    }

    private function dummyHash(): string
    {
        self::$dummyPasswordHash ??= password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        return self::$dummyPasswordHash;
    }
}
