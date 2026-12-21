<?php

namespace App\Http\Controllers;

use App\Models\InventoryItem;
use App\Models\LiteratureRequest;
use App\Models\User;
use App\Notifications\LiteratureRequestStageNotification;
use App\Services\InventoryLedgerService;
use App\Services\LiteratureRequests\LiteratureRequestAccess as Access;
use App\Services\LiteratureRequests\LiteratureRequestService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

/**
 * The literature committee's side: filling the service bodies' invoices
 * from the lit stock and returning them.
 */
class LiteratureCommitteeController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
        ];
    }

    public function committeeDashboard()
    {
        abort_unless(Access::isLitCommittee(Auth::user()), 403);

        $month = Carbon::now()->startOfMonth();

        $requests = LiteratureRequest::where('type', 'servicebody')
            ->whereIn('status', ['sent_to_committee', 'returned_by_committee'])
            ->orderBy('month', 'desc')
            ->get();

        return view('literature_requests.committee_dashboard', compact('requests', 'month'));
    }

    public function committeeEdit($id)
    {
        abort_unless(Access::isLitCommittee(Auth::user()), 403);

        $litRequest = $this->sentInvoice($id);
        $allItems = InventoryItem::orderBy('name')->get();

        return view('literature_requests.committee_edit', compact('litRequest', 'allItems'));
    }

    /**
     * Save the fulfilled quantities and return the invoice to the service body.
     */
    public function committeeUpdate(Request $request, $id, LiteratureRequestService $requests)
    {
        abort_unless(Access::isLitCommittee(Auth::user()), 403);

        $litRequest = $this->sentInvoice($id);
        $litRequest->load(['items', 'serviceBody']);

        $requests->fulfil($litRequest, $request->input('quantities', []), Auth::user());

        if ($litRequest->service_body_id) {
            $sbUsers = User::where('service_body_id', $litRequest->service_body_id)->get();
            if ($sbUsers->isNotEmpty()) {
                Notification::send($sbUsers, new LiteratureRequestStageNotification($litRequest->fresh(), 'returned'));
            }
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Invoice updated and returned to Service Body successfully.',
                'live_state' => app(InventoryLedgerService::class)->getLiveInventoryState(),
            ]);
        }

        return redirect()->route('literature-requests.committee')->with('success', __('messages.flash.literature_requests.invoice_updated_returned'));
    }

    /**
     * Only a service body's combined invoice that its treasurer has sent can be filled.
     */
    private function sentInvoice($id): LiteratureRequest
    {
        return LiteratureRequest::where('type', 'servicebody')
            ->whereIn('status', Access::SENT_STATUSES)
            ->findOrFail($id);
    }
}
