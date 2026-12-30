<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Transaction;
use App\Models\User;
use App\Support\RoleCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Every change to who can do what goes through here, on the web and in the
 * API: it refuses changes that would destroy records or lock admins out, saves
 * all-or-nothing, and records the change in the activity log.
 */
final class UserAccess
{
    /**
     * Records the database deletes together with the user (ON DELETE CASCADE).
     */
    private const OWNED = [
        'groups' => 'user_id',
        'direct_online_groups' => 'user_id',
        'calendar_events' => 'user_id',
        'custom_forms' => 'user_id',
        'change_requests' => 'user_id',
        'inventory_slips' => 'issued_by',
        'inventory_transactions' => 'user_id',
        'stocktaking_sessions' => 'user_id',
    ];

    /** Records that would go with the user's groups. */
    private const OWNED_THROUGH_GROUPS = ['meetings', 'agendas', 'literature_requests'];

    /**
     * What would be deleted along with this user. Counted straight from the
     * tables, so records already in the bin are included.
     *
     * @return array<string, int>
     */
    public function linkedRecords(User $user): array
    {
        $counts = [];
        foreach (self::OWNED as $table => $column) {
            $counts[$table] = DB::table($table)->where($column, $user->id)->count();
        }

        $groupIds = DB::table('groups')->where('user_id', $user->id)->pluck('id');
        foreach ($groupIds->isEmpty() ? [] : self::OWNED_THROUGH_GROUPS as $table) {
            $counts[$table] = DB::table($table)->whereIn('group_id', $groupIds)->count();
        }

        return array_filter($counts);
    }

    /** Why this user may not be deactivated, or null when it is fine. */
    public function deactivationProblem(User $user, ?User $actor): ?string
    {
        if ($actor && $actor->is($user)) {
            return __('access.not_yourself');
        }

        return $this->isLastActiveSuperAdmin($user) ? __('access.last_super_admin') : null;
    }

    /** Why this user may not be deleted, or null when it is fine. */
    public function deletionProblem(User $user, ?User $actor): ?string
    {
        if ($problem = $this->deactivationProblem($user, $actor)) {
            return $problem;
        }

        $linked = $this->linkedRecords($user);

        return $linked === [] ? null : __('access.has_linked_records', [
            'name' => $user->display_name ?: $user->name,
            'records' => collect($linked)
                ->map(fn (int $count, string $table) => __("access.records.{$table}").': '.$count)
                ->implode(__('access.separator')),
        ]);
    }

    /**
     * Why these roles may not be saved for the user, or null when it is fine.
     *
     * @param  array<int, int|string>  $roles
     */
    public function roleChangeProblem(User $user, array $roles, ?User $actor): ?string
    {
        if (! $user->hasRole(RoleCatalog::SUPER_ADMIN)
            || $this->findRoles($roles)->contains('name', RoleCatalog::SUPER_ADMIN)) {
            return null;
        }

        if ($actor && $actor->is($user)) {
            return __('access.not_own_super_admin');
        }

        return $this->isLastActiveSuperAdmin($user) ? __('access.last_super_admin') : null;
    }

    /**
     * Set the user's roles and direct permissions.
     *
     * @param  array<int, int|string>  $roles
     * @param  array<int, string>  $permissions
     */
    public function setAccess(User $user, array $roles, array $permissions): void
    {
        DB::transaction(function () use ($user, $roles, $permissions) {
            $before = $this->accessOf($user);
            $user->syncRoles($this->findRoles($roles));
            $user->syncPermissions($permissions);
            $this->log($user, $before, $this->accessOf($user));
        });
    }

    /**
     * Set what a role allows. Goes through the permission package, so the
     * change applies to everyone with the role on their next request.
     *
     * @param  array<int, int|string>  $permissionIds
     */
    public function setRolePermissions(Role $role, array $permissionIds): void
    {
        DB::transaction(function () use ($role, $permissionIds) {
            $names = fn (): array => $role->permissions()->orderBy('name')->pluck('name')->all();
            $before = ['permissions' => $names()];
            $role->syncPermissions(Permission::whereIn('id', $permissionIds)->get());
            $this->log($role, $before, ['permissions' => $names()]);

            // The package clears its cache before the commit, when another
            // request could still read and cache the old list.
            DB::afterCommit(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());
        });
    }

    /** Why this role may not be deleted, or null when it is fine. */
    public function roleDeletionProblem(Role $role): ?string
    {
        if (RoleCatalog::isProtected($role->name)) {
            return __('messages.system_role_cannot_be_deleted');
        }

        $users = $role->users()->count();

        return $users > 0 ? __('access.role_in_use', ['count' => $users]) : null;
    }

    /** Stop the user signing in, without touching anything they own. */
    public function deactivate(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->forceFill(['deactivated_at' => now()])->save();
            $user->tokens()->delete();
        });
    }

    public function reactivate(User $user): void
    {
        $user->forceFill(['deactivated_at' => null])->save();
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->delete();
        });
    }

    private function isLastActiveSuperAdmin(User $user): bool
    {
        if ($user->isDeactivated() || ! $user->hasRole(RoleCatalog::SUPER_ADMIN)) {
            return false;
        }

        return User::whereHas('roles', fn ($query) => $query->where('name', RoleCatalog::SUPER_ADMIN))
            ->whereKeyNot($user->id)
            ->get()
            ->every(fn (User $admin) => $admin->isDeactivated());
    }

    /**
     * @param  array<int, int|string>  $roles  names (the form) or ids
     * @return Collection<int, Role>
     */
    private function findRoles(array $roles): Collection
    {
        [$ids, $names] = collect($roles)->partition(fn ($role) => is_numeric($role));

        return Role::whereIn('name', $names)->orWhereIn('id', $ids)->get();
    }

    /**
     * @return array{roles: array<int, string>, permissions: array<int, string>}
     */
    private function accessOf(User $user): array
    {
        return [
            'roles' => $user->roles()->orderBy('name')->pluck('name')->all(),
            'permissions' => $user->permissions()->orderBy('name')->pluck('name')->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function log(Model $subject, array $before, array $after): void
    {
        if ($before === $after) {
            return;
        }

        Transaction::create([
            'model' => class_basename($subject),
            'operation' => 'update',
            'details' => ['id' => $subject->getKey(), 'name' => $subject->getAttribute('name')] + $after,
            'old_values' => $before,
            'new_values' => $after,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
            'user_id' => auth()->id(),
        ]);
    }
}
