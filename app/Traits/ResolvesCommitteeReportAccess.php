<?php

namespace App\Traits;

use App\Models\CommitteeReport;
use App\Services\CommitteeReportAccess;
use Illuminate\Support\Facades\Auth;

/**
 * Controller shortcuts for CommitteeReportAccess, using the signed-in user.
 */
trait ResolvesCommitteeReportAccess
{
    protected function getServiceCommittee()
    {
        return CommitteeReportAccess::committeeFor(Auth::user());
    }

    protected function isRsc()
    {
        return CommitteeReportAccess::isRsc(Auth::user());
    }

    protected function canManageArchive(): bool
    {
        return CommitteeReportAccess::canManageArchive(Auth::user());
    }

    protected function isRestrictedConsumer($user)
    {
        return CommitteeReportAccess::isRestrictedConsumer($user);
    }

    protected function authorizeReportView(CommitteeReport $report): void
    {
        abort_unless(CommitteeReportAccess::canView($report, Auth::user()), 403, 'Unauthorized');
    }
}
