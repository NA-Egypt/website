<?php

namespace App\Services;

use App\Models\ServiceBodyAgenda;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may see which service body agendas. Shared by the web and API controllers.
 *
 * - RSC and super admins see everything.
 * - ServiceBody members see every agenda of their own service body, plus
 *   other bodies' released ones.
 * - Everyone else (GSRs, committees, guests) sees released agendas only.
 */
final class ServiceBodyAgendaAccess
{
    public static function isRsc(?Authenticatable $user): bool
    {
        return $user instanceof User && AccessRules::allows($user, 'manage all service body agendas');
    }

    /**
     * Statuses the user may save on an agenda. Approving is for RSC and super
     * admins only; service bodies submit and wait for that approval.
     *
     * @return array<int, string>
     */
    public static function allowedStatuses(?Authenticatable $user): array
    {
        return self::isRsc($user) ? ['draft', 'submitted', 'approved'] : ['draft', 'submitted'];
    }

    public static function isRestrictedConsumer(?Authenticatable $user): bool
    {
        return ! self::isRsc($user) && ! ($user instanceof User && AccessRules::allows($user, 'see own service body groups'));
    }

    public static function ownsServiceBody(?Authenticatable $user, ?int $serviceBodyId): bool
    {
        return $user instanceof User
            && $serviceBodyId !== null
            && $user->service_body_id !== null
            && (int) $user->service_body_id === $serviceBodyId
            && AccessRules::allows($user, 'see own service body groups');
    }

    public static function canView(ServiceBodyAgenda $agenda, ?Authenticatable $user): bool
    {
        return self::isRsc($user)
            || self::ownsServiceBody($user, $agenda->service_body_id)
            || $agenda->isReleased();
    }

    /**
     * Limit a query to the agendas the user may see.
     *
     * @param  Builder<ServiceBodyAgenda>  $query
     * @return Builder<ServiceBodyAgenda>
     */
    public static function scopeVisibleTo(Builder $query, ?Authenticatable $user): Builder
    {
        if (self::isRsc($user)) {
            return $query;
        }

        if (self::isRestrictedConsumer($user)) {
            return $query->released();
        }

        $serviceBodyId = $user instanceof User ? $user->service_body_id : null;

        return $query->where(function (Builder $q) use ($serviceBodyId) {
            /** @var Builder<ServiceBodyAgenda> $q */
            $q->when($serviceBodyId, fn ($q) => $q->where('service_body_id', $serviceBodyId))
                ->orWhere(fn ($q) => $q->released());
        });
    }
}
