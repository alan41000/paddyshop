<?php
declare(strict_types=1);

namespace app\Modules\Admin\Presentation\Http;

use think\exception\ValidateException;
use think\Validate;

/** HTTP input rules shared by the Admin controllers and initialization command. */
final class AdminInput
{
    public static function check(array $input, array $rules): array
    {
        foreach ($input as $field => $value) {
            if ($value !== null && !is_scalar($value)) {
                throw new ValidateException('Expected scalar input');
            }
            if (in_array($field, ['username', 'password', 'current_password', 'new_password', 'password_confirmation', 'name', 'status', 'enabled', 'permission_type', 'sort_order', 'page', 'per_page'], true)
                && ($value === null || $value === '')) {
                throw new ValidateException('Field cannot be empty');
            }
        }
        (new Validate())->rule($rules)->failException(true)->check($input);
        return $input;
    }

    public static function account(array $input, bool $create): array
    {
        self::check($input, [
            'username' => ($create ? 'require|' : '') . 'string|regex:/^[a-zA-Z0-9_-]{4,100}$/',
            'password' => ($create ? 'require|' : '') . 'string|max:72',
            'display_name' => 'string|max:100', 'email' => 'email|max:254',
            'status' => 'integer|in:1,2',
        ]);
        if (isset($input['username'])) {
            $input['username'] = strtolower($input['username']);
        }
        if (array_key_exists('email', $input)) {
            $input['email'] = empty($input['email']) ? null : strtolower($input['email']);
        }
        if (isset($input['status'])) {
            $input['status'] = (int) $input['status'];
        }
        self::nonempty($input);
        return $input;
    }

    public static function role(array $input, bool $create): array
    {
        if (array_key_exists('code', $input) && (!is_string($input['code']) || $input['code'] === '')) {
            throw new ValidateException('Role code cannot be empty');
        }
        self::check($input, [
            'code' => ($create ? 'require|' : '') . 'string|regex:/^[a-z][a-z0-9_]{1,99}$/',
            'name' => ($create ? 'require|' : '') . 'string|max:150',
            'description' => 'string|max:500', 'enabled' => 'boolean',
        ]);
        self::boolean($input);
        self::nonempty($input);
        return $input;
    }

    public static function permission(array $input, bool $create): array
    {
        self::check($input, [
            'parent_id' => 'integer|gt:0', 'code' => 'string|max:150',
            'name' => ($create ? 'require|' : '') . 'string|max:150',
            'permission_key' => 'string|max:180|regex:/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/',
            'route_path' => 'string|max:255', 'component' => 'string|max:255',
            'icon' => 'string|max:100', 'permission_type' => 'integer|in:0,1,2',
            'sort_order' => 'integer|between:-2147483648,2147483647', 'enabled' => 'boolean',
        ]);
        foreach (['parent_id', 'permission_type', 'sort_order'] as $field) {
            if (isset($input[$field])) {
                $input[$field] = $field === 'parent_id' ? self::id($input[$field]) : (int) $input[$field];
            }
        }
        foreach (['parent_id', 'permission_key', 'code', 'route_path', 'component', 'icon'] as $field) {
            if (array_key_exists($field, $input) && $input[$field] === '') {
                $input[$field] = null;
            }
        }
        self::boolean($input);
        self::nonempty($input);
        return $input;
    }

    public static function ids(mixed $values): array
    {
        if (!is_array($values) || !array_is_list($values) || count($values) > 1000) {
            throw new ValidateException('Expected a list of up to 1000 identifiers');
        }
        return array_values(array_unique(array_map(self::id(...), $values)));
    }

    public static function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D', (string) $value)
            || strlen((string) $value) > strlen((string) PHP_INT_MAX)
            || (strlen((string) $value) === strlen((string) PHP_INT_MAX) && strcmp((string) $value, (string) PHP_INT_MAX) > 0)) {
            throw new ValidateException('Invalid identifier');
        }
        return (int) $value;
    }

    public static function pagination(array $input): array
    {
        self::check($input, ['page' => 'integer|between:1,1000000', 'per_page' => 'integer|between:1,100']);
        return [(int) ($input['page'] ?? 1), (int) ($input['per_page'] ?? 20)];
    }

    private static function boolean(array &$input): void
    {
        if (array_key_exists('enabled', $input)) {
            if (!in_array($input['enabled'], [true, false, 0, 1, '0', '1'], true)) {
                throw new ValidateException('Invalid enabled value');
            }
            $input['enabled'] = in_array($input['enabled'], [true, 1, '1'], true);
        }
    }

    private static function nonempty(array $input): void
    {
        if ($input === []) {
            throw new ValidateException('Provide at least one field');
        }
    }
}
