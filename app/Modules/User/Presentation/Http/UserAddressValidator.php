<?php
declare(strict_types=1);

namespace app\Modules\User\Presentation\Http;

use think\exception\ValidateException;
use think\Validate;

final class UserAddressValidator
{
    private const RULES = [
        'label' => 'string|max:60',
        'recipient_name' => 'require|string|max:100',
        'phone' => 'require|string|regex:/^1[3-9][0-9]{9}$/',
        'region_province_id' => 'require|integer|gt:0',
        'region_city_id' => 'require|integer|gt:0',
        'region_district_id' => 'integer|gt:0',
        'address_line' => 'require|string|max:500',
        'postal_code' => 'string|max:20',
        'is_default' => 'boolean',
    ];

    public static function address(array $input, bool $create): array
    {
        foreach ($input as $value) {
            if ($value !== null && !is_scalar($value)) {
                throw new ValidateException('Expected scalar address fields');
            }
        }
        $rules = self::RULES;
        if (!$create) {
            foreach (['recipient_name', 'phone', 'region_province_id', 'region_city_id', 'address_line'] as $field) {
                $rules[$field] = substr($rules[$field], strlen('require|'));
            }
        }
        (new Validate())->rule($rules)->failException(true)->check($input);
        if ($input === []) {
            throw new ValidateException('Provide at least one address field');
        }
        foreach (['region_province_id', 'region_city_id', 'region_district_id'] as $field) {
            if (isset($input[$field])) {
                $input[$field] = (int) $input[$field];
            }
        }
        if (isset($input['is_default'])) {
            if (!in_array($input['is_default'], [true, false, 0, 1, '0', '1'], true)) {
                throw new ValidateException('Invalid default address value');
            }
            $input['is_default'] = in_array($input['is_default'], [true, 1, '1'], true);
        }
        return $input;
    }

    public static function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D', (string) $value)
            || strlen((string) $value) > strlen((string) PHP_INT_MAX)
            || (strlen((string) $value) === strlen((string) PHP_INT_MAX) && strcmp((string) $value, (string) PHP_INT_MAX) > 0)) {
            throw new ValidateException('Invalid address identifier');
        }
        return (int) $value;
    }
}
