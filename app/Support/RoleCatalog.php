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

    public static function isProtected(string $name): bool
    {
        return in_array(strtolower($name), array_map('strtolower', self::PROTECTED), true);
    }
}
