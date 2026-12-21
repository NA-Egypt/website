<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\LiteratureRequest;
use App\Models\ServiceBody;
use App\Models\User;
use App\Notifications\LiteratureRequestStageNotification;
use App\Services\LiteratureRequests\LiteratureRequestAccess as Access;
use App\Services\LiteratureRequests\LiteratureRequestService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

/**
 * The service body treasurer's side: reviewing group carts and sending
 * the combined monthly invoice to the literature committee.
 */
class LiteratureTreasurerController extends Controller implements HasMiddleware
{
    public function __construct(private LiteratureRequestService $requests) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
        ];
    }

    public function treasurerDashboard(Request $request)
    {
        $user = Auth::user();
        if (! Access::isServiceBodyStaff($user) && ! Access::isAdmin($user)) {
            abort(403, 'Unauthorized');
        }

        $serviceBodyId = $user->service_body_id;
        if (Access::isAdmin($user) || ! $serviceBodyId) {
            // Admin or user without fixed service_body_id can select service body
            $serviceBodyId = $request->input('service_body_id', $serviceBodyId ?: (ServiceBody::first()->id ?? null));
        }

        if (! $serviceBodyId) {
            return redirect()->route('dashboard')->with('error', __('messages.flash.literature_requests.no_service_body'));
        }

        $serviceBody = ServiceBody::find($serviceBodyId);
        $month = Carbon::now()->startOfMonth();

        // From the cutoff day the combined invoice is rebuilt on every visit.
        if (Carbon::now()->day >= Access::GSR_CUTOFF_DAY) {
            $this->requests->syncAccumulatedInvoice($serviceBodyId, $month);
        }

        $groupRequests = LiteratureRequest::where('service_body_id', $serviceBodyId)
            ->where('month', $month)
            ->where('type', 'group')
            ->whereIn('status', ['draft', 'submitted', 'approved'])
            ->with(['group', 'items'])
            ->get();

        $accumulatedRequest = LiteratureRequest::where('service_body_id', $serviceBodyId)
            ->where('month', $month)
            ->where('type', 'servicebody')
            ->first();

        $allServiceBodies = ServiceBody::orderBy('ar_name')->get();
        $serviceBodyGroups = Group::where('service_body_id', $serviceBodyId)->orderBy('ar_name')->get();

        $isAccumulatedSent = $accumulatedRequest && in_array($accumulatedRequest->status, Access::SENT_STATUSES, true);

        return view('literature_requests.treasurer_dashboard', compact(
            'serviceBody', 'groupRequests', 'accumulatedRequest', 'month', 'allServiceBodies', 'serviceBodyId', 'serviceBodyGroups', 'isAccumulatedSent'
        ));
    }

    /**
     * Send the combined invoice to the literature committee.
     */
    public function approveAndSend($id)
    {
        $litRequest = LiteratureRequest::findOrFail($id);
        abort_unless(Access::managesServiceBodyOf(Auth::user(), $litRequest), 403);

        $litRequest->update(['status' => 'sent_to_committee']);

        $litUsers = User::whereHas('roles', fn ($q) => $q->where('name', 'Lit User'))->get();
        if ($litUsers->isNotEmpty()) {
            Notification::send($litUsers, new LiteratureRequestStageNotification($litRequest, 'approved'));
        }

        return redirect()->back()->with('success', __('messages.flash.literature_requests.accumulated_approved'));
    }

    /**
     * Move a group's cart between draft and submitted.
     */
    public function toggleGroupRequestStatus(Request $request, $id)
    {
        $litRequest = LiteratureRequest::where('type', 'group')->findOrFail($id);
        abort_unless(Access::managesServiceBodyOf(Auth::user(), $litRequest), 403);

        $month = $litRequest->month;
        $group = $litRequest->group;
        abort_unless($group !== null, 404);

        if (Access::isCartLocked(Auth::user(), $group, $month)) {
            return redirect()->back()->with('error', __('messages.locked_after_19th'));
        }

        $newStatus = ($litRequest->status === 'submitted') ? 'draft' : 'submitted';
        $litRequest->update(['status' => $newStatus]);

        $this->requests->syncAccumulatedInvoice($litRequest->service_body_id, $month);

        $msg = ($newStatus === 'submitted')
            ? __('messages.request_submitted_success')
            : __('messages.request_moved_to_draft_success');

        return redirect()->back()->with('success', $msg);
    }
}
