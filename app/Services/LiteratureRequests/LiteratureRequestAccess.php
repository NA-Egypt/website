<?php

namespace App\Services\LiteratureRequests;

use App\Models\Group;
use App\Models\LiteratureRequest;
use App\Models\User;
use App\Services\AccessRules;
use Carbon\CarbonInterface;

/**
 * Who does what in the monthly literature request flow:
 * a group's GSR fills a cart, the service body's treasurer combines the
 * carts into one invoice and sends it, and the literature committee
 * fulfils it from the lit stock.
 */
final class LiteratureRequestAccess
{
    /** Day of the month after which a GSR can no longer change their cart. */
    public const GSR_CUTOFF_DAY = 22;

    /** Invoice statuses after which group carts for that month are frozen. */
    public const SENT_STATUSES = ['sent_to_committee', 'returned_by_committee', 'approved'];

    public static function isAdmin(User $user): bool
    {
        return $user->hasRole('super admin');
    }

    /** Treasurers and service body members manage their own service body's requests. */
    public static function isServiceBodyStaff(User $user): bool
    {
        // Being super admin does not make someone part of a service body.
        return self::isAdmin($user) ? $user->hasRole(['Treasurer', 'ServiceBody']) : AccessRules::allows($user, 'send service body requests');
    }

    public static function isLitCommittee(User $user): bool
    {
        return AccessRules::allows($user, 'fulfil service body requests');
    }

    /** A GSR may look back at their own group's requests. */
    public static function seesOwnGroup(User $user): bool
    {
        return AccessRules::allows($user, 'see own group requests');
    }

    /**
     * The group whose cart the user is working on. Admins and service body
     * staff may pick one (`group_id`); a GSR always gets their own group.
     */
    public static function currentGroup(User $user, mixed $groupId = null): ?Group
    {
        if (self::isAdmin($user)) {
            return $groupId ? Group::find($groupId) : Group::first();
        }

        if (self::isServiceBodyStaff($user)) {
            if ($groupId) {
                $group = Group::find($groupId);
                if ($group && $group->service_body_id == $user->service_body_id) {
                    return $group;
                }
            }

            return Group::where('service_body_id', $user->service_body_id)->first();
        }

        return Group::where('user_id', $user->id)->first();
    }

    /**
     * Whether a group's cart for the month can no longer be changed: once the
     * combined invoice is sent, for everyone; for a GSR also after the cutoff day.
     */
    public static function isCartLocked(User $user, Group $group, CarbonInterface $month): bool
    {
        $invoice = LiteratureRequest::where('service_body_id', $group->service_body_id)
            ->where('month', $month)
            ->where('type', 'servicebody')
            ->first();

        if ($invoice && in_array($invoice->status, self::SENT_STATUSES, true)) {
            return true;
        }

        if (self::isAdmin($user) || self::isServiceBodyStaff($user)) {
            return false;
        }

        return now()->day > self::GSR_CUTOFF_DAY;
    }

    /** Whether service body staff (or an admin) may act on this request. */
    public static function managesServiceBodyOf(User $user, LiteratureRequest $request): bool
    {
        return self::isAdmin($user)
            || (self::isServiceBodyStaff($user) && $request->service_body_id === $user->service_body_id);
    }
}
