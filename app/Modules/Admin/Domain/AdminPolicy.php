<?php
declare(strict_types=1);

namespace app\Modules\Admin\Domain;

use app\Shared\Exception\BusinessException;

final class AdminPolicy
{
    public const SUPER_ROLE = 'super_admin';
    public const ACTIVE = 1;
    public const DISABLED = 2;
    public const SESSION_SECONDS = 86400;
    public const DIRECTORY = 0;
    public const MENU = 1;
    public const ACTION = 2;

    public static function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function password(string $password): string
    {
        if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new BusinessException('ADMIN_INPUT_INVALID', 'Password must contain 12 to 72 bytes');
        }
        return password_hash($password, PASSWORD_DEFAULT);
    }

    public static function publicAdmin(array $admin): array
    {
        return array_intersect_key($admin, array_flip([
            'id', 'username', 'display_name', 'email', 'status', 'last_login_time',
            'last_login_ip', 'created_time', 'updated_time',
        ]));
    }

    public static function enabled(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 't'], true);
    }

    public static function super(array $roles): bool
    {
        foreach ($roles as $role) {
            if ($role['code'] === self::SUPER_ROLE && self::enabled($role['enabled'])) {
                return true;
            }
        }
        return false;
    }

    /** Disabled/missing ancestors suppress both navigation and API grants; cycles fail closed. */
    public static function effective(array $permissions): array
    {
        $index = array_column($permissions, null, 'id');
        return array_values(array_filter($permissions, static function (array $item) use ($index): bool {
            $seen = [];
            while (true) {
                if (isset($seen[$item['id']]) || !self::enabled($item['enabled'])) {
                    return false;
                }
                $seen[$item['id']] = true;
                if ($item['parent_id'] === null) {
                    return true;
                }
                $item = $index[$item['parent_id']] ?? null;
                if ($item === null) {
                    return false;
                }
            }
        }));
    }

    /** Include structural ancestors, never unauthorized clickable menu destinations. */
    public static function menuTree(array $permissions, array $grantedIds, bool $super): array
    {
        $effective = self::effective($permissions);
        $byId = array_column($effective, null, 'id');
        $visible = [];
        foreach ($effective as $permission) {
            if ((int) $permission['permission_type'] === self::ACTION) {
                continue;
            }
            if (!$super && !in_array((int) $permission['id'], $grantedIds, true)) {
                continue;
            }
            $visible[$permission['id']] = $permission;
            $parent = $permission['parent_id'];
            while ($parent !== null && isset($byId[$parent])) {
                $ancestor = $byId[$parent];
                if (!$super && !in_array((int) $parent, $grantedIds, true)) {
                    $ancestor['route_path'] = null;
                    $ancestor['component'] = null;
                    $ancestor['permission_key'] = null;
                }
                $visible[$parent] ??= $ancestor;
                $parent = $ancestor['parent_id'];
            }
        }
        return self::tree(array_values($visible));
    }

    /** Full editor tree, including disabled permissions and action nodes. */
    public static function tree(array $items): array
    {
        $build = static function (?int $parent) use (&$build, $items): array {
            $nodes = [];
            foreach ($items as $item) {
                if (($item['parent_id'] === null ? null : (int) $item['parent_id']) === $parent) {
                    $item['children'] = $build((int) $item['id']);
                    $nodes[] = $item;
                }
            }
            usort($nodes, static fn (array $a, array $b): int => [(int) $a['sort_order'], (int) $a['id']] <=> [(int) $b['sort_order'], (int) $b['id']]);
            return $nodes;
        };
        return $build(null);
    }
}
