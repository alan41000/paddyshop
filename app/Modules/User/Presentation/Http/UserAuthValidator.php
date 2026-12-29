<?php
declare(strict_types=1);

namespace app\Modules\User\Presentation\Http;

use think\Validate;

final class UserAuthValidator extends Validate
{
    protected $rule = [
        'username' => 'require|string|max:100',
        'password' => 'require|string|passwordBytes:8,72',
        'current_password' => 'require|string|passwordBytes:0,72',
        'new_password' => 'require|string|passwordBytes:8,72',
        'password_confirmation' => 'require|string|passwordBytes:8,72',
        'client_type' => 'string|max:40',
        'device_id' => 'string|max:128',
        'device_name' => 'string|max:160',
        'nickname' => 'string|max:100',
        'avatar_url' => 'string|max:2048',
        'gender' => 'integer|between:0,32767',
        'birthday_time' => 'integer|between:0,2147483647',
    ];

    protected $scene = [
        'register' => ['username', 'password'],
        'login' => ['username', 'password', 'client_type', 'device_id', 'device_name'],
        'profile' => ['nickname', 'avatar_url', 'gender', 'birthday_time'],
        'password' => ['current_password', 'new_password', 'password_confirmation'],
    ];

    public function passwordBytes(mixed $value, string $rule): bool
    {
        [$minimum, $maximum] = array_map('intval', explode(',', $rule, 2));
        $length = strlen((string) $value);
        return $length >= $minimum && $length <= $maximum;
    }
}
