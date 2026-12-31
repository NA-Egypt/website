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
        return $user !== null && $user->hasRole(['super admin', 'rsc']);
    }

    public static function canViewServiceBody(ServiceBody $serviceBody, ?User $user): bool
    {
        return self::seesAll($user)
            || ($user !== null && $user->hasRole('ServiceBody') && (int) $user->service_body_id === $serviceBody->id);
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

        $serviceBodyId = $user?->hasRole('ServiceBody') ? $user->service_body_id : null;
        $isGsr = (bool) $user?->hasRole('gsr');
        if (! $serviceBodyId && ! $isGsr) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('group', fn (Builder $group) => $group->where(function (Builder $own) use ($user, $serviceBodyId, $isGsr) {
            $own->when($serviceBodyId, fn (Builder $q) => $q->orWhere('service_body_id', $serviceBodyId))
                ->when($isGsr, fn (Builder $q) => $q->orWhere('user_id', $user?->id));
        }));
    }
}
