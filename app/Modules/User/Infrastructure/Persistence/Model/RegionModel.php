<?php
declare(strict_types=1);

namespace app\Modules\User\Infrastructure\Persistence\Model;

use think\Model;

final class RegionModel extends Model
{
    protected function getBaseOptions(): array
    {
        return [
            'name' => 'region',
            'pk' => 'id',
            'schema' => [
                'id' => 'integer', 'parent_id' => 'integer', 'code' => 'string',
                'name' => 'string', 'level' => 'integer', 'sort_order' => 'integer',
                'enabled' => 'boolean', 'created_time' => 'integer', 'updated_time' => 'integer',
            ],
        ];
    }
}
