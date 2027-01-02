<?php
declare(strict_types=1);

namespace app\Modules\Admin\Infrastructure\Persistence\Model;

use think\Model;

final class AdminRolePermissionModel extends Model
{
    protected function getBaseOptions(): array
    {
        return [
            'name' => 'admin_role_permission',
            'pk' => ['admin_role_id', 'admin_permission_id'],
            'autoWriteTimestamp' => false,
            'schema' => [
                'admin_role_id' => 'integer',
                'admin_permission_id' => 'integer',
            ],
        ];
    }
}
