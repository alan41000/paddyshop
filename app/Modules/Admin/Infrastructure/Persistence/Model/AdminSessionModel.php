<?php
declare(strict_types=1);

namespace app\Modules\Admin\Infrastructure\Persistence\Model;

use think\Model;

final class AdminSessionModel extends Model
{
    protected function getBaseOptions(): array
    {
        return [
            'name' => 'admin_session',
            'pk' => 'id',
            'autoWriteTimestamp' => 'int',
            'createTime' => 'created_time',
            'updateTime' => 'updated_time',
            'schema' => [
                'id' => 'integer',
                'admin_user_id' => 'integer',
                'token_hash' => 'string',
                'client_type' => 'string',
                'device_id' => 'integer',
                'device_name' => 'string',
                'ip_address' => 'string',
                'user_agent' => 'string',
                'issued_time' => 'integer',
                'expires_time' => 'integer',
                'revoked_time' => 'integer',
                'revocation_reason' => 'string',
                'last_used_time' => 'integer',
                'replaced_by_session_id' => 'integer',
                'created_time' => 'integer',
                'updated_time' => 'integer',
            ],
        ];
    }
}
