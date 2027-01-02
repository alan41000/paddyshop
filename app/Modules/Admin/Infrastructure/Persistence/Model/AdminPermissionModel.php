<?php
declare(strict_types=1);

namespace app\Modules\Admin\Infrastructure\Persistence\Model;

use think\Model;

final class AdminPermissionModel extends Model
{
    protected function getBaseOptions(): array
    {
        return [
            'name' => 'admin_permission',
            'pk' => 'id',
            'autoWriteTimestamp' => false,
            'schema' => [
                'id' => 'integer',
                'parent_id' => 'integer',
                'code' => 'string',
                'name' => 'string',
                'permission_key' => 'string',
                'route_path' => 'string',
                'component' => 'string',
                'icon' => 'string',
                'permission_type' => 'integer',
                'sort_order' => 'integer',
                'enabled' => 'boolean',
            ],
            'type' => ['enabled' => 'boolean'],
        ];
    }
}
