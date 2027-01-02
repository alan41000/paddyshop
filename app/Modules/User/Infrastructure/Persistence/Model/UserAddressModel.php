<?php
declare(strict_types=1);

namespace app\Modules\User\Infrastructure\Persistence\Model;

use think\Model;

final class UserAddressModel extends Model
{
    protected function getBaseOptions(): array
    {
        return [
            'name' => 'user_address',
            'pk' => 'id',
            'autoWriteTimestamp' => 'int',
            'createTime' => 'created_time',
            'updateTime' => 'updated_time',
            'schema' => [
                'id' => 'integer', 'user_id' => 'integer', 'label' => 'string',
                'recipient_name' => 'string', 'phone' => 'string',
                'region_province_id' => 'integer', 'region_city_id' => 'integer',
                'region_district_id' => 'integer', 'province_name' => 'string',
                'city_name' => 'string', 'district_name' => 'string',
                'address_line' => 'string', 'postal_code' => 'string',
                'is_default' => 'boolean', 'created_time' => 'integer', 'updated_time' => 'integer',
            ],
        ];
    }
}
