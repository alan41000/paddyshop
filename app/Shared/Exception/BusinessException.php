<?php
declare(strict_types=1);

namespace app\Shared\Exception;

use RuntimeException;

/** Only explicitly safe public messages belong here; no HTTP dependency. */
final class BusinessException extends RuntimeException
{
    public function __construct(private string $errorCode, string $publicMessage)
    {
        if (!preg_match('/^[A-Z][A-Z0-9_]{0,63}$/D', $errorCode)) {
            throw new \InvalidArgumentException('Invalid business error code');
        }
        parent::__construct($publicMessage);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
