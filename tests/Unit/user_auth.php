<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use app\Modules\User\Application\Contract\LoginRateLimiter;
use app\Modules\User\Application\Contract\UnitOfWork;
use app\Modules\User\Domain\Repository\UserAccountRepository;
use app\Modules\User\Domain\Repository\UserSessionRepository;
use app\Modules\User\Application\UserAuthService;
use app\Modules\User\Presentation\Http\UserAuthValidator;
use app\Modules\User\Infrastructure\Persistence\Model\UserModel;
use app\Modules\User\Infrastructure\Persistence\Model\UserSessionModel;
use app\Shared\Exception\BusinessException;

final class MemoryUserStore
{
    public array $users = [];
    public array $sessions = [];
    public int $nextUserId = 1;
    public int $nextSessionId = 1;
}

final class MemoryUserAccounts implements UserAccountRepository
{
    public function __construct(private MemoryUserStore $store)
    {
    }

    public function findByUsername(string $username): ?array
    {
        foreach ($this->store->users as $user) {
            if ($user['username'] === $username && $user['deleted_time'] === null) {
                return $user;
            }
        }
        return null;
    }

    public function findById(int $userId): ?array
    {
        return $this->store->users[$userId] ?? null;
    }

    public function create(array $account): int
    {
        $id = $this->store->nextUserId++;
        $now = time();
        $this->store->users[$id] = $account + ['id' => $id, 'created_time' => $now, 'updated_time' => $now, 'deleted_time' => null];
        return $id;
    }

    public function update(int $userId, array $changes): int
    {
        if (!isset($this->store->users[$userId])) {
            return 0;
        }
        $this->store->users[$userId] = array_merge($this->store->users[$userId], $changes, ['updated_time' => time()]);
        return 1;
    }
}

final class MemoryUserSessions implements UserSessionRepository
{
    public function __construct(private MemoryUserStore $store)
    {
    }

    public function findByTokenHash(string $tokenHash): ?array
    {
        foreach ($this->store->sessions as $session) {
            if ($session['token_hash'] === $tokenHash) {
                return $session;
            }
        }
        return null;
    }

    public function create(array $session): int
    {
        $id = $this->store->nextSessionId++;
        $now = time();
        $this->store->sessions[$id] = $session + ['id' => $id, 'created_time' => $now, 'updated_time' => $now, 'revoked_time' => null, 'replaced_by_session_id' => null];
        return $id;
    }

    public function replaceIfActive(int $sessionId, string $tokenHash, int $now, int $replacementId): int
    {
        $session = $this->store->sessions[$sessionId] ?? null;
        if ($session === null || $session['token_hash'] !== $tokenHash || $session['revoked_time'] !== null || $session['expires_time'] <= $now) {
            return 0;
        }
        $this->store->sessions[$sessionId] = array_merge($session, [
            'revoked_time' => $now, 'revocation_reason' => 'rotated', 'replaced_by_session_id' => $replacementId, 'updated_time' => $now,
        ]);
        return 1;
    }

    public function revokeCurrent(int $userId, int $sessionId, int $now, string $reason): int
    {
        $session = $this->store->sessions[$sessionId] ?? null;
        if ($session === null || $session['user_id'] !== $userId || $session['revoked_time'] !== null || $session['expires_time'] <= $now) {
            return 0;
        }
        $this->store->sessions[$sessionId]['revoked_time'] = $now;
        $this->store->sessions[$sessionId]['revocation_reason'] = $reason;
        $this->store->sessions[$sessionId]['updated_time'] = $now;
        return 1;
    }

    public function revokeAll(int $userId, int $now, string $reason): int
    {
        $count = 0;
        foreach ($this->store->sessions as $id => $session) {
            if ($session['user_id'] === $userId && $session['revoked_time'] === null && $session['expires_time'] > $now) {
                $this->store->sessions[$id]['revoked_time'] = $now;
                $this->store->sessions[$id]['revocation_reason'] = $reason;
                $this->store->sessions[$id]['updated_time'] = $now;
                $count++;
            }
        }
        return $count;
    }

    public function listActive(int $userId, int $now): array
    {
        return array_values(array_map(static function (array $session): array {
            unset($session['token_hash']);
            return $session;
        }, array_filter($this->store->sessions, static fn (array $session): bool =>
            $session['user_id'] === $userId && $session['revoked_time'] === null && $session['expires_time'] > $now
        )));
    }

    public function touchIfDue(int $sessionId, int $now, int $interval): void
    {
        $session = $this->store->sessions[$sessionId] ?? null;
        if ($session !== null && (($session['last_used_time'] ?? null) === null || $session['last_used_time'] < $now - $interval)) {
            $this->store->sessions[$sessionId]['last_used_time'] = $now;
            $this->store->sessions[$sessionId]['updated_time'] = $now;
        }
    }
}

final class MemoryUnitOfWork implements UnitOfWork
{
    public function __construct(private MemoryUserStore $store)
    {
    }

    public function run(callable $operation): mixed
    {
        $snapshot = serialize($this->store);
        try {
            return $operation();
        } catch (Throwable $exception) {
            $restored = unserialize($snapshot, ['allowed_classes' => [MemoryUserStore::class]]);
            $this->store->users = $restored->users;
            $this->store->sessions = $restored->sessions;
            $this->store->nextUserId = $restored->nextUserId;
            $this->store->nextSessionId = $restored->nextSessionId;
            throw $exception;
        }
    }
}

final class MemoryLoginRateLimiter implements LoginRateLimiter
{
    public array $failures = [];

    public function assertAllowed(string $username, string $ipAddress, int $now): void
    {
        if (($this->failures[$ipAddress] ?? 0) >= 10) {
            throw new BusinessException('AUTH_RATE_LIMITED', 'Too many login attempts; try again later');
        }
    }

    public function recordFailure(string $username, string $ipAddress, int $now): void
    {
        $this->failures[$ipAddress] = ($this->failures[$ipAddress] ?? 0) + 1;
    }

    public function clear(string $username, string $ipAddress): void
    {
        $this->failures[$ipAddress] = 0;
    }
}

$store = new MemoryUserStore();
$userModel = new UserModel();
$sessionModel = new UserSessionModel();
check($userModel->getName() === 'user' && $userModel->getPk() === 'id', 'User Model table and primary key');
check($sessionModel->getName() === 'user_session' && $sessionModel->getPk() === 'id', 'UserSession Model table and primary key');
check($userModel->getAutoWriteTimestamp() === 'int' && $sessionModel->getAutoWriteTimestamp() === 'int', 'Models enable integer auto timestamps');
check($userModel->getOption('createTime') === 'created_time' && $userModel->getOption('updateTime') === 'updated_time', 'User Model maps auto timestamp fields');
check($sessionModel->getOption('createTime') === 'created_time' && $sessionModel->getOption('updateTime') === 'updated_time', 'UserSession Model maps auto timestamp fields');
check(isset($userModel->getOption('schema')['password_hash']), 'User Model schema includes persisted password hash field');
check(isset($sessionModel->getOption('schema')['token_hash']), 'UserSession Model schema includes persisted token hash field');
$validator = new UserAuthValidator();
check($validator->scene('register')->check(['username' => 'consumer', 'password' => 'password-safe']), 'register input validation');
check($validator->scene('register')->check(['username' => 'consumer', 'password' => '密码密码']), 'password byte policy accepts UTF-8 input safely');
try {
    $validator->scene('register')->check(['username' => 'consumer', 'password' => 'short']);
    throw new RuntimeException('weak registration password accepted');
} catch (think\exception\ValidateException $expected) {
    check($expected->getError() !== '', 'validation failure contains framework diagnostic');
}

$users = new MemoryUserAccounts($store);
$sessions = new MemoryUserSessions($store);
$limiter = new MemoryLoginRateLimiter();
$service = new UserAuthService($users, $sessions, new MemoryUnitOfWork($store), $limiter);

$registered = $service->register('ConsumerOne', 'correct horse battery');
check($registered['username'] === 'consumerone', 'username canonicalized');
check(!array_key_exists('password_hash', $registered), 'password hash is not public');
check(password_verify('correct horse battery', $store->users[1]['password_hash']), 'password stored as password hash');
check(is_int($store->users[1]['created_time']) && is_int($store->users[1]['updated_time']), 'registration persistence supplies integer timestamps');

$first = $service->login('CONSUMERONE', 'correct horse battery', '127.0.0.1', ['device_name' => 'Laptop']);
$second = $service->login('consumerone', 'correct horse battery', '127.0.0.2', ['device_name' => 'Phone']);
check(strlen($first['token']) === 43 && $first['token'] !== $second['token'], 'random independent opaque tokens');
check($store->sessions[1]['token_hash'] === hash('sha256', $first['token']), 'only token hash is persisted');
check(!in_array($first['token'], $store->sessions[1], true), 'raw token is absent from session row');
check(count($service->sessions(1)) === 2, 'multiple device sessions are independent');
check(!$service->revokeSession(2, $second['session_id']), 'another account cannot revoke the session');

$identity = $service->authenticate($first['token']);
check($identity['user_id'] === 1 && $identity['session_id'] === $first['session_id'], 'token authenticates session owner');
$refreshed = $service->refresh($identity, $first['token'], '127.0.0.1', []);
check($store->sessions[$first['session_id']]['replaced_by_session_id'] === $refreshed['session_id'], 'rotation links replacement session');
check($store->sessions[$first['session_id']]['revocation_reason'] === 'rotated', 'rotation revokes old session');
try {
    $service->authenticate($first['token']);
    throw new RuntimeException('rotated token remained valid');
} catch (BusinessException $expected) {
    check($expected->errorCode() === 'SESSION_INVALID', 'rotated token rejected');
}

$staleIdentity = $identity;
$beforeCount = count($store->sessions);
try {
    $service->refresh($staleIdentity, $first['token'], '127.0.0.1', []);
    throw new RuntimeException('replayed refresh unexpectedly succeeded');
} catch (BusinessException $expected) {
    check($expected->errorCode() === 'SESSION_INVALID', 'replayed refresh rejected');
}
check(count($store->sessions) === $beforeCount, 'failed refresh transaction rolls back new session');

$profile = $service->updateProfile(1, ['nickname' => 'One']);
check($profile['nickname'] === 'One' && !isset($profile['password_hash']), 'profile update returns safe fields');
check($service->revokeSession(1, $second['session_id']), 'owner can revoke own device');
check(!$service->revokeSession(1, $second['session_id']), 'revoked session cannot be revoked twice');

$third = $service->login('consumerone', 'correct horse battery', '127.0.0.3', []);
check($service->logoutAll(1) === 1, 'logout all revokes every active session');
try {
    $service->authenticate($third['token']);
    throw new RuntimeException('logout-all left session valid');
} catch (BusinessException $expected) {
    check($expected->errorCode() === 'SESSION_INVALID', 'logout-all invalidates token');
}

$fourth = $service->login('consumerone', 'correct horse battery', '127.0.0.4', []);
$service->logout($service->authenticate($fourth['token']));
try {
    $service->authenticate($fourth['token']);
    throw new RuntimeException('logout left session valid');
} catch (BusinessException $expected) {
    check($expected->errorCode() === 'SESSION_INVALID', 'current-device logout invalidates token');
}

$fifth = $service->login('consumerone', 'correct horse battery', '127.0.0.5', []);
$store->sessions[$fifth['session_id']]['expires_time'] = time() - 1;
try {
    $service->authenticate($fifth['token']);
    throw new RuntimeException('expired session remained valid');
} catch (BusinessException $expected) {
    check($expected->errorCode() === 'SESSION_INVALID', 'expired session rejected');
}

$sixth = $service->login('consumerone', 'correct horse battery', '127.0.0.6', []);
$service->changePassword(1, 'correct horse battery', 'an even better password', 'an even better password');
check(password_verify('an even better password', $store->users[1]['password_hash']), 'password change rehashes password');
check($service->sessions(1) === [], 'password change revokes all active sessions');
try {
    $service->authenticate($sixth['token']);
    throw new RuntimeException('password change left session valid');
} catch (BusinessException $expected) {
    check($expected->errorCode() === 'SESSION_INVALID', 'password change invalidates token');
}

echo "PASS User application registration, login, multi-session, rotation, replay, profile and password flows\n";
