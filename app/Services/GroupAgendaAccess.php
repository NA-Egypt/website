<?php

namespace App\Services;

use App\Models\Agenda;
use App\Models\ServiceBody;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may read the agendas groups send to their service body.
 *
 * - RSC and super admins read all of them.
 * - ServiceBody members read those of the groups in their service body.
 * - GSRs read those of the group they run.
 * - Nobody else does.
 */
final class GroupAgendaAccess
{
    public static function seesAll(?User $user): bool
    {
        return $user !== null && AccessRules::allows($user, 'manage all group agendas');
    }

    /** Reads or writes some group agendas; which ones is up to canView() and the group itself. */
    public static function hasAny(?User $user): bool
    {
        return $user !== null && (self::seesAll($user) || self::servesBody($user) || self::runsGroup($user));
    }

    public static function servesBody(User $user): bool
    {
        return AccessRules::allows($user, 'see own service body groups');
    }

    public static function runsGroup(User $user): bool
    {
        return AccessRules::allows($user, 'manage own group');
    }

    public static function canViewServiceBody(ServiceBody $serviceBody, ?User $user): bool
    {
        return self::seesAll($user)
            || ($user !== null && (int) $user->service_body_id === $serviceBody->id && self::servesBody($user));
    }

    public static function canView(Agenda $agenda, ?User $user): bool
    {
        return self::scopeVisibleTo(Agenda::query()->whereKey($agenda->getKey()), $user)->exists();
    }

    /**
     * Limit a query to the agendas the user may read.
     *
     * @param  Builder<Agenda>  $query
     * @return Builder<Agenda>
     */
    public static function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }

        $serviceBodyId = $user && self::servesBody($user) ? $user->service_body_id : null;
        $isGsr = $user && self::runsGroup($user);
        if (! $serviceBodyId && ! $isGsr) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('group', fn (Builder $group) => $group->where(function (Builder $own) use ($user, $serviceBodyId, $isGsr) {
            $own->when($serviceBodyId, fn (Builder $q) => $q->orWhere('service_body_id', $serviceBodyId))
                ->when($isGsr, fn (Builder $q) => $q->orWhere('user_id', $user?->id));
        }));
    }
}
