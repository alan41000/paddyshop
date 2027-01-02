<?php
declare(strict_types=1);

namespace app\Modules\Admin\Infrastructure\Persistence\Model;

use think\Model;

final class AdminRoleModel extends Model
{
    protected function getBaseOptions(): array
    {
        return [
            'name' => 'admin_role',
            'pk' => 'id',
            'autoWriteTimestamp' => 'int',
            'createTime' => 'created_time',
            'updateTime' => 'updated_time',
            'schema' => [
                'id' => 'integer',
                'code' => 'string',
                'name' => 'string',
                'description' => 'string',
                'enabled' => 'boolean',
                'created_time' => 'integer',
                'updated_time' => 'integer',
            ],
            'type' => ['enabled' => 'boolean'],
        ];
    }
}
