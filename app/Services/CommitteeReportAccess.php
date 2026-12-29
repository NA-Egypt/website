<?php

namespace App\Services;

use App\Models\CommitteeReport;
use App\Models\ServiceCommittee;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may see which committee reports. Shared by the web and API controllers.
 *
 * - Super admins see everything.
 * - RSC sees submitted and approved reports.
 * - A committee sees its own reports and its workgroups' in any status.
 * - Restricted consumers (GSRs, area service bodies, guests) see approved
 *   reports from the 10th of the month after the meeting.
 * - Any other signed-in user (e.g. other committees) sees submitted and
 *   approved reports.
 */
final class CommitteeReportAccess
{
    /** The RSC's own committee record, used when an RSC user files a report. */
    private const RSC_COMMITTEE_ID = 83;

    private const RSC_COMMITTEE_EMAIL = 'RSC@naegypt.org';

    public static function isSuperAdmin(?Authenticatable $user): bool
    {
        return $user instanceof User && $user->hasRole('super admin');
    }

    public static function isRsc(?Authenticatable $user): bool
    {
        return $user instanceof User && $user->hasRole(['super admin', 'rsc']);
    }

    public static function isRestrictedConsumer(?Authenticatable $user): bool
    {
        return ! $user instanceof User || $user->hasRole(['ServiceBody', 'gsr']);
    }

    public static function committeeFor(?Authenticatable $user): ?ServiceCommittee
    {
        if (! $user instanceof User) {
            return null;
        }

        if ($user->hasRole('rsc')) {
            $rscCommittee = ServiceCommittee::find(self::RSC_COMMITTEE_ID)
                ?: ServiceCommittee::where('email', self::RSC_COMMITTEE_EMAIL)->first();
            if ($rscCommittee) {
                return $rscCommittee;
            }
        }

        return ServiceCommittee::where('user_id', $user->id)
            ->orWhere('email', $user->email)
            ->first();
    }

    /**
     * Whether the reports list has anything to show this user. Menus use it too,
     * so nobody is offered a link that answers "forbidden".
     */
    public static function canOpenList(?Authenticatable $user): bool
    {
        return self::isRsc($user) || self::isRestrictedConsumer($user) || self::committeeFor($user) !== null;
    }

    /**
     * Whether the user's committee wrote the report, or is the parent of the workgroup that did.
     */
    public static function owns(?ServiceCommittee $committee, CommitteeReport $report): bool
    {
        if (! $committee) {
            return false;
        }

        return (int) $report->service_committee_id === (int) $committee->id
            || (int) $report->serviceCommittee()->value('parent_id') === (int) $committee->id;
    }

    public static function canView(CommitteeReport $report, ?Authenticatable $user): bool
    {
        if (self::isSuperAdmin($user)) {
            return true;
        }

        if (self::isRsc($user)) {
            return in_array($report->status, ['submitted', 'approved'], true);
        }

        if (self::owns(self::committeeFor($user), $report)) {
            return true;
        }

        if (self::isRestrictedConsumer($user)) {
            return $report->isReleased();
        }

        return in_array($report->status, ['submitted', 'approved'], true);
    }

    /**
     * Limit an archive or export query to the reports the user may see.
     * Unlike canView(), a parent committee's workgroup drafts are not included.
     *
     * @param  Builder<CommitteeReport>  $query
     * @return Builder<CommitteeReport>
     */
    public static function scopeVisibleTo(Builder $query, ?Authenticatable $user): Builder
    {
        if (self::isSuperAdmin($user)) {
            return $query->whereIn('status', ['draft', 'submitted', 'approved']);
        }

        if (self::isRsc($user)) {
            return $query->whereIn('status', ['submitted', 'approved']);
        }

        $committeeId = self::committeeFor($user)?->id;
        $restricted = self::isRestrictedConsumer($user);

        return $query->where(function (Builder $q) use ($committeeId, $restricted) {
            $q->when($committeeId, fn ($q) => $q->where('service_committee_id', $committeeId));
            $restricted
                ? $q->orWhere(fn ($q) => $q->released())
                : $q->orWhereIn('status', ['submitted', 'approved']);
        });
    }
}
