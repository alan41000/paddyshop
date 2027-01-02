<?php
declare(strict_types=1);

namespace app\Modules\Admin\Infrastructure\Persistence\Model;

use think\Model;

final class AdminUserModel extends Model
{
    protected function getBaseOptions(): array
    {
        return [
            'name' => 'admin_user',
            'pk' => 'id',
            'autoWriteTimestamp' => 'int',
            'createTime' => 'created_time',
            'updateTime' => 'updated_time',
            'schema' => [
                'id' => 'integer',
                'username' => 'string',
                'password_hash' => 'string',
                'display_name' => 'string',
                'email' => 'string',
                'status' => 'integer',
                'last_login_time' => 'integer',
                'last_login_ip' => 'string',
                'created_time' => 'integer',
                'updated_time' => 'integer',
            ],
        ];
    }
}
