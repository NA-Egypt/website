<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

/**
 * The roles the code itself refers to by name. Renaming or deleting one would
 * silently cut off everyone who holds it, so neither the dashboard nor the API
 * allows it.
 */
final class RoleCatalog
{
    public const SUPER_ADMIN = 'super admin';

    public const PROTECTED = [
        self::SUPER_ADMIN,
        'rsc',
        'Committees',
        'Workgroups',
        'gsr',
        'ServiceBody',
        'Lit User',
        'Store Manager',
        'Treasurer',
        'Phoneline',
    ];

    /** Roles that only work inside one service body. */
    public const NEEDS_SERVICE_BODY = ['ServiceBody', 'Treasurer'];

    /**
     * Built-in roles first, in the order above, then the others by name.
     *
     * @param  Collection<int, Role>  $roles
     * @return Collection<int, Role>
     */
    public static function sort(Collection $roles): Collection
    {
        $order = array_flip(self::PROTECTED);

        return $roles->sortBy(fn (Role $role) => sprintf('%03d %s', $order[$role->name] ?? 999, $role->name))->values();
    }

    /** The role's name in the reader's language; custom roles keep their own. */
    public static function label(string $name): string
    {
        return trans('roles')[$name]['label'] ?? $name;
    }

    /** One line on what the role allows, or an empty string. */
    public static function description(string $name): string
    {
        return trans('roles')[$name]['description'] ?? '';
    }

    /** What admins wrote about the role, or else the built-in line. */
    public static function describe(Role $role): string
    {
        return (string) ($role->getAttribute('description') ?: self::description($role->name));
    }

    public static function isProtected(string $name): bool
    {
        return in_array(strtolower($name), array_map('strtolower', self::PROTECTED), true);
    }
}
