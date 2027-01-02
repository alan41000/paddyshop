<?php
use app\ExceptionHandle;
use app\Modules\User\Application\Contract\LoginRateLimiter;
use app\Modules\User\Application\Contract\UnitOfWork;
use app\Modules\User\Domain\Repository\UserAccountRepository;
use app\Modules\User\Domain\Repository\UserAddressRepository;
use app\Modules\User\Domain\Repository\UserSessionRepository;
use app\Modules\User\Infrastructure\Persistence\ThinkPhpUserAddressRepository;
use app\Modules\User\Infrastructure\Persistence\ThinkPhpUnitOfWork;
use app\Modules\User\Infrastructure\Persistence\ThinkPhpUserAccountRepository;
use app\Modules\User\Infrastructure\Persistence\ThinkPhpUserSessionRepository;
use app\Modules\User\Infrastructure\Security\FileLoginRateLimiter;
use app\Request;

// 容器Provider定义文件
return [
    \app\Modules\Admin\Domain\Repository\AdminRepository::class => \app\Modules\Admin\Infrastructure\Persistence\ThinkPhpAdminRepository::class,
    \app\Modules\Admin\Application\Contract\LoginRateLimiter::class => \app\Modules\Admin\Infrastructure\Security\FileLoginRateLimiter::class,
    'think\Request'          => Request::class,
    'think\exception\Handle' => ExceptionHandle::class,
    UserAccountRepository::class => ThinkPhpUserAccountRepository::class,
    UserAddressRepository::class => ThinkPhpUserAddressRepository::class,
    UserSessionRepository::class => ThinkPhpUserSessionRepository::class,
    UnitOfWork::class => ThinkPhpUnitOfWork::class,
    LoginRateLimiter::class => FileLoginRateLimiter::class,
];
