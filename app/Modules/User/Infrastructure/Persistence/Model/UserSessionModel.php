<?php
declare(strict_types=1);

namespace app\Modules\User\Infrastructure\Persistence\Model;

use think\Model;

/** Persistence mapping for the existing V2 user_session table. */
final class UserSessionModel extends Model
{
    protected function getBaseOptions(): array
    {
        return [
            'name' => 'user_session',
            'pk' => 'id',
            'autoWriteTimestamp' => 'int',
            'createTime' => 'created_time',
            'updateTime' => 'updated_time',
            'schema' => [
                'id' => 'integer',
                'user_id' => 'integer',
                'token_hash' => 'string',
                'client_type' => 'string',
                'device_id' => 'string',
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
