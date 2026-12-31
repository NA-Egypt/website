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
     * "roles", "or" and "addresses" are the old check: one of these role names,
     * one of these permissions, or an account with one of these addresses. An
     * old check with "except" lets in everyone but those roles. "permission" is
     * the new one, and "or with" another that includes it. "needs" is asked both ways.
     */
    public const RULES = [
        'see the ledger' => [
            'area' => 'literature', 'permission' => 'view lit ledger',
            'roles' => ['Lit User', 'Store Manager', 'rsc'], 'or' => ['view lit ledger'],
        ],
        'see slips' => [
            'area' => 'literature', 'permission' => 'view inventory slips',
            'roles' => ['Lit User', 'Store Manager', 'rsc'], 'or' => ['view inventory slips'],
        ],
        'confirm slips' => [
            'area' => 'literature', 'permission' => 'acknowledge inventory slips',
            'roles' => ['Lit User'], 'or' => ['acknowledge inventory slips'],
        ],
        // The store pages themselves already ask for "manage store".
        'change prices in the store list' => [
            'area' => 'literature', 'permission' => 'view lit inventory', 'needs' => 'manage store',
            'roles' => ['Lit User', 'Committees'], 'or' => ['view lit inventory'],
        ],
        'reconcile literature' => [
            'area' => 'literature', 'permission' => 'reconcile literature',
            'roles' => ['Lit User', 'Committees'], 'or' => ['view lit inventory'],
        ],
        'manage committee orders' => [
            'area' => 'literature', 'permission' => 'manage committee literature',
            'roles' => ['Lit User'], 'or' => [],
        ],
        'fulfil service body requests' => [
            'area' => 'literature', 'permission' => 'fulfil literature requests',
            'roles' => ['Lit User', 'Store Manager'], 'or' => [],
        ],
        'send service body requests' => [
            'area' => 'literature', 'permission' => 'send literature requests',
            'roles' => ['Treasurer', 'ServiceBody'], 'or' => [],
        ],
        'see own group requests' => [
            'area' => 'literature', 'permission' => 'view group literature requests',
            'roles' => ['gsr'], 'or' => [],
        ],
        'use the helpline' => [
            'area' => 'helpline', 'permission' => 'manage helpline',
            'roles' => ['Phoneline'], 'or' => ['manage helpline'],
            'addresses' => ['phone@naegypt.org', 'pr@naegypt.org'],
        ],
        // The old check here also names "manage helpline", which did not exist
        // on the live site. It is left out so that adding it opens nothing.
        'list helpline calls in the app' => [
            'area' => 'helpline', 'permission' => 'manage helpline',
            'roles' => ['Phoneline'], 'or' => ['Phoneline', 'super admin'],
        ],
        'see API analytics' => [
            'area' => 'analytics', 'permission' => 'view api analytics',
            'roles' => [], 'or' => [],
        ],
        'write events' => [
            'area' => 'calendar', 'permission' => 'create calendar events',
            'roles' => ['rsc', 'Committees', 'ServiceBody'], 'or' => ['create calendar events'],
        ],
        'manage all events' => [
            'area' => 'calendar', 'permission' => 'manage calendar events',
            'roles' => ['rsc'], 'or' => ['manage calendar events'],
        ],
        // The yearly calendar page has its own, slightly different, old checks.
        'write events on the yearly page' => [
            'area' => 'calendar', 'permission' => 'create calendar events',
            'roles' => ['rsc', 'Committees', 'ServiceBody'], 'or' => ['create calendar events', 'can_manage_calendar'],
        ],
        'manage all events on the yearly page' => [
            'area' => 'calendar', 'permission' => 'manage calendar events',
            'roles' => ['rsc'], 'or' => [],
        ],
        'review committee reports' => [
            'area' => 'reports', 'permission' => 'review committee reports',
            'roles' => ['rsc'], 'or' => [],
        ],
        'manage the reports archive' => [
            'area' => 'reports', 'permission' => 'manage reports archive',
            'roles' => ['rsc'], 'or' => [],
        ],
        'read reports before release day' => [
            'area' => 'reports', 'permission' => 'read reports before release day', 'or with' => 'review committee reports',
            'roles' => [], 'or' => [], 'except' => ['ServiceBody', 'gsr'],
        ],
        // Which workgroups they reach still depends on the committee they run.
        'manage workgroups' => [
            'area' => 'reports', 'permission' => 'manage workgroups',
            'roles' => ['Committees', 'rsc', 'Workgroups'], 'or' => [],
        ],
        'see all groups and meetings' => [
            'area' => 'groups', 'permission' => 'view all groups and meetings',
            'roles' => ['rsc'], 'or' => [],
        ],
        'manage online groups' => [
            'area' => 'groups', 'permission' => 'manage online groups',
            'roles' => ['rsc'], 'or' => [],
        ],
        'manage all group agendas' => [
            'area' => 'groups', 'permission' => 'manage all group agendas',
            'roles' => ['rsc'], 'or' => [],
        ],
        // Approving is part of it. "approve sb agenda" does not count: some
        // service body members hold it, and approval belongs to RSC.
        'manage all service body agendas' => [
            'area' => 'groups', 'permission' => 'manage all service body agendas',
            'roles' => ['rsc'], 'or' => [],
        ],
        // Only the group they run, and only the service body they are assigned to.
        'manage own group' => [
            'area' => 'groups', 'permission' => 'manage own group',
            'roles' => ['gsr'], 'or' => [],
        ],
        'see own service body groups' => [
            'area' => 'groups', 'permission' => 'view own service body groups',
            'roles' => ['ServiceBody'], 'or' => [],
        ],
    ];

    /** Permissions that only start to count when their area is switched over. */
    private const NEW = [
        'reconcile literature' => 'literature',
        'manage committee literature' => 'literature',
        'fulfil literature requests' => 'literature',
        'send literature requests' => 'literature',
        'view group literature requests' => 'literature',
        'view api analytics' => 'analytics',
        'review committee reports' => 'reports',
        'manage reports archive' => 'reports',
        'read reports before release day' => 'reports',
        'manage workgroups' => 'reports',
        'view all groups and meetings' => 'groups',
        'manage online groups' => 'groups',
        'manage all group agendas' => 'groups',
        'manage all service body agendas' => 'groups',
        'manage own group' => 'groups',
        'view own service body groups' => 'groups',
    ];

    /** Old permissions that stop counting once their area is switched over. */
    private const RETIRED = [
        'Phoneline' => 'helpline',
        'super admin' => 'helpline',
        'can_manage_calendar' => 'calendar',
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
        ['roles' => $roles, 'or' => $permissions] = self::RULES[$rule];

        return self::meetsNeeds($user, $rule)
            && ($user->hasRole([RoleCatalog::SUPER_ADMIN, ...$roles])
                || $user->canAny($permissions)
                || in_array($user->email, self::RULES[$rule]['addresses'] ?? [], true)
                || (isset(self::RULES[$rule]['except']) && ! $user->hasRole(self::RULES[$rule]['except'])));
    }

    public static function byPermission(User $user, string $rule): bool
    {
        return self::meetsNeeds($user, $rule) && $user->canAny(array_filter([self::RULES[$rule]['permission'], self::RULES[$rule]['or with'] ?? null]));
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

    /** @return list<string> */
    public static function noLongerInEffect(): array
    {
        return array_keys(array_filter(self::RETIRED, fn (string $area) => self::usesPermissions($area)));
    }

    /** Once a day for each person and rule, so a busy page cannot fill the log. */
    private static function writeDown(User $user, string $rule, bool $new): void
    {
        if (Cache::add("access-difference:{$user->id}:{$rule}:".now()->toDateString(), true, now()->endOfDay())) {
            Log::channel('access')->warning('difference', ['user_id' => $user->id, 'rule' => $rule, 'permission_says' => $new ? 'yes' : 'no']);
        }
    }
}
