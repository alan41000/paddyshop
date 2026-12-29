<?php
declare(strict_types=1);

namespace app\Modules\User\Infrastructure\Persistence\Model;

use think\Model;

/** Persistence mapping for the existing V2 user table. */
final class UserModel extends Model
{
    protected function getBaseOptions(): array
    {
        return [
            'name' => 'user',
            'pk' => 'id',
            'autoWriteTimestamp' => 'int',
            'createTime' => 'created_time',
            'updateTime' => 'updated_time',
            'schema' => [
                'id' => 'integer',
                'username' => 'string',
                'mobile' => 'string',
                'email' => 'string',
                'password_hash' => 'string',
                'status' => 'integer',
                'nickname' => 'string',
                'avatar_url' => 'string',
                'gender' => 'integer',
                'birthday_time' => 'integer',
                'referrer_id' => 'integer',
                'last_login_time' => 'integer',
                'last_login_ip' => 'string',
                'created_time' => 'integer',
                'updated_time' => 'integer',
                'deleted_time' => 'integer',
            ],
        ];
    }
}
