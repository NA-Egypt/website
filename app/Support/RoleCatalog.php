<?php

namespace App\Support;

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

    public static function isProtected(string $name): bool
    {
        return in_array(strtolower($name), array_map('strtolower', self::PROTECTED), true);
    }
}
