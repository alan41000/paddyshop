<?php
declare(strict_types=1);

namespace app\Modules\User\Domain;

final class SessionPolicy
{
    public const TOKEN_BYTES = 32;
    public const LIFETIME_SECONDS = 86400;
    public const LAST_USED_UPDATE_INTERVAL = 300;

    public static function issueToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(self::TOKEN_BYTES)), '+/', '-_'), '=');
    }

    public static function tokenHash(string $token): string
    {
        return hash('sha256', $token);
    }
}
