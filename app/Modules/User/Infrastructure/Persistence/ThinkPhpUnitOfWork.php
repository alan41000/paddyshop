<?php
declare(strict_types=1);

namespace app\Modules\User\Infrastructure\Persistence;

use app\Modules\User\Application\Contract\UnitOfWork;
use think\facade\Db;

final class ThinkPhpUnitOfWork implements UnitOfWork
{
    public function run(callable $operation): mixed
    {
        return Db::transaction($operation);
    }
}
