<?php
declare(strict_types=1);

namespace app\Modules\User\Application\Contract;

interface UnitOfWork
{
    public function run(callable $operation): mixed;
}
