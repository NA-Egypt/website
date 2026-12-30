<?php

namespace App\Services;

use App\Models\User;
use App\Support\RoleCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Moves access from role names to permissions, one area at a time. While an
 * area is not listed in config/access.php the role names decide, and a case
 * where the permission would answer differently is only written down.
 *
 * Only about what someone may do. Whose records they reach (own group,
 * committee or service body) stays with the caller.
 */
final class AccessRules
{
    /**
     * "roles" and "or" are the old check: one of these role names, or already
     * this permission. "permission" is the new one. "needs" is asked both ways.
     */
    public const RULES = [
        'see the ledger' => [
            'area' => 'literature', 'permission' => 'view lit ledger',
            'roles' => ['Lit User', 'Store Manager', 'rsc'], 'or' => 'view lit ledger',
        ],
        'see slips' => [
            'area' => 'literature', 'permission' => 'view inventory slips',
            'roles' => ['Lit User', 'Store Manager', 'rsc'], 'or' => 'view inventory slips',
        ],
        'confirm slips' => [
            'area' => 'literature', 'permission' => 'acknowledge inventory slips',
            'roles' => ['Lit User'], 'or' => 'acknowledge inventory slips',
        ],
        // The store pages themselves already ask for "manage store".
        'change prices in the store list' => [
            'area' => 'literature', 'permission' => 'view lit inventory', 'needs' => 'manage store',
            'roles' => ['Lit User', 'Committees'], 'or' => 'view lit inventory',
        ],
        'reconcile literature' => [
            'area' => 'literature', 'permission' => 'reconcile literature',
            'roles' => ['Lit User', 'Committees'], 'or' => 'view lit inventory',
        ],
        'manage committee orders' => [
            'area' => 'literature', 'permission' => 'manage committee literature',
            'roles' => ['Lit User'], 'or' => null,
        ],
        'fulfil service body requests' => [
            'area' => 'literature', 'permission' => 'fulfil literature requests',
            'roles' => ['Lit User', 'Store Manager'], 'or' => null,
        ],
        'send service body requests' => [
            'area' => 'literature', 'permission' => 'send literature requests',
            'roles' => ['Treasurer', 'ServiceBody'], 'or' => null,
        ],
        'see own group requests' => [
            'area' => 'literature', 'permission' => 'view group literature requests',
            'roles' => ['gsr'], 'or' => null,
        ],
    ];

    /** Permissions that only start to count when their area is switched over. */
    private const NEW = [
        'reconcile literature' => 'literature',
        'manage committee literature' => 'literature',
        'fulfil literature requests' => 'literature',
        'send literature requests' => 'literature',
        'view group literature requests' => 'literature',
    ];

    public static function allows(User $user, string $rule): bool
    {
        if ($user->hasRole(RoleCatalog::SUPER_ADMIN)) {
            return true;
        }

        $old = self::byRole($user, $rule);

        try {
            $new = self::byPermission($user, $rule);
            if ($new !== $old) {
                self::writeDown($user, $rule, $new);
            }

            return self::usesPermissions(self::RULES[$rule]['area']) ? $new : $old;
        } catch (\Throwable $e) {
            // Comparing must never get in anyone's way.
            rescue(fn () => report($e), report: false);

            return $old;
        }
    }

    public static function byRole(User $user, string $rule): bool
    {
        ['roles' => $roles, 'or' => $permission] = self::RULES[$rule];

        return self::meetsNeeds($user, $rule)
            && ($user->hasRole([RoleCatalog::SUPER_ADMIN, ...$roles]) || ($permission !== null && $user->can($permission)));
    }

    public static function byPermission(User $user, string $rule): bool
    {
        return self::meetsNeeds($user, $rule) && $user->can(self::RULES[$rule]['permission']);
    }

    private static function meetsNeeds(User $user, string $rule): bool
    {
        $needs = self::RULES[$rule]['needs'] ?? null;

        return $needs === null || $user->can($needs);
    }

    public static function usesPermissions(string $area): bool
    {
        return in_array($area, (array) config('access.by_permission'), true);
    }

    /** @return list<string> */
    public static function notInEffectYet(): array
    {
        return array_keys(array_filter(self::NEW, fn (string $area) => ! self::usesPermissions($area)));
    }

    /** Once a day for each person and rule, so a busy page cannot fill the log. */
    private static function writeDown(User $user, string $rule, bool $new): void
    {
        if (Cache::add("access-difference:{$user->id}:{$rule}:".now()->toDateString(), true, now()->endOfDay())) {
            Log::channel('access')->warning('difference', ['user_id' => $user->id, 'rule' => $rule, 'permission_says' => $new ? 'yes' : 'no']);
        }
    }
}
