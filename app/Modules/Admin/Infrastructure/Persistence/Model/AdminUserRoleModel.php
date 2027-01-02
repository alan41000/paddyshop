<?php
declare(strict_types=1);

namespace app\Modules\Admin\Infrastructure\Persistence\Model;

use think\Model;

final class AdminUserRoleModel extends Model
{
    protected function getBaseOptions(): array
    {
        return [
            'name' => 'admin_user_role',
            'pk' => ['admin_user_id', 'admin_role_id'],
            'autoWriteTimestamp' => false,
            'schema' => [
                'admin_user_id' => 'integer',
                'admin_role_id' => 'integer',
            ],
        ];
    }
}
