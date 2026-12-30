<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\InventoryItem;
use App\Models\LiteratureRequest;
use App\Models\User;
use App\Notifications\LiteratureRequestStageNotification;
use App\Services\DateNumberHelper;
use App\Services\LiteratureRequests\LiteratureRequestAccess as Access;
use App\Services\LiteratureRequests\LiteratureRequestService;
use App\Services\MpdfService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

/**
 * A group's monthly literature cart, plus the request archive and invoice PDFs.
 */
class LiteratureRequestController extends Controller implements HasMiddleware
{
    public function __construct(private LiteratureRequestService $requests) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
        ];
    }

    /**
     * GSR/Group Cart view
     */
    public function cart(Request $request)
    {
        $group = $this->currentGroup($request);
        if (! $group) {
            return redirect()->route('dashboard')->with('error', __('messages.flash.literature_requests.group_required'));
        }

        $user = Auth::user();
        $month = Carbon::now()->startOfMonth();
        $isLocked = Access::isCartLocked($user, $group, $month);

        // Check if there is an existing request for this month
        $requestData = LiteratureRequest::where('group_id', $group->id)
            ->where('month', $month)
            ->first();

        // Get available items from store or literature (quantity > 0)
        $items = InventoryItem::where(function ($q) {
            $q->where('store_quantity', '>', 0)
                ->orWhere('lit_quantity', '>', 0);
        })->orderBy('name')->get();

        if (Access::isAdmin($user)) {
            $allGroups = Group::orderBy('ar_name')->get();
        } elseif (Access::isServiceBodyStaff($user)) {
            $allGroups = Group::where('service_body_id', $user->service_body_id)->orderBy('ar_name')->get();
        } else {
            $allGroups = collect();
        }

        return view('literature_requests.cart', [
            'group' => $group,
            'request' => $requestData,
            'items' => $items,
            'isLocked' => $isLocked,
            'month' => $month,
            'allGroups' => $allGroups,
        ]);
    }

    /**
     * Add / Update items in group cart
     */
    public function updateCart(Request $request)
    {
        $group = $this->currentGroup($request);
        if (! $group) {
            return redirect()->back()->with('error', __('messages.flash.literature_requests.no_group_associated'));
        }

        $month = Carbon::now()->startOfMonth();

        if (Access::isCartLocked(Auth::user(), $group, $month)) {
            return redirect()->back()->with('error', __('messages.locked_after_19th'));
        }

        $action = $request->input('action', 'draft');
        $newStatus = ($action === 'submit') ? 'submitted' : 'draft';

        // Find or create request
        $litRequest = LiteratureRequest::firstOrCreate([
            'group_id' => $group->id,
            'service_body_id' => $group->service_body_id,
            'month' => $month,
            'type' => 'group',
        ], [
            'status' => $newStatus,
            'total_items_count' => 0,
            'total_price' => 0.00,
        ]);

        $litRequest->status = $newStatus;
        $litRequest->save();

        $this->requests->replaceItems($litRequest, $request->input('quantities', [])); // [item_id => qty]

        // Auto-sync accumulated invoice if draft exists
        $this->requests->syncAccumulatedInvoice($group->service_body_id, $month);

        $successMsg = ($newStatus === 'submitted')
            ? __('messages.request_submitted_success')
            : __('messages.item_updated_success');

        return redirect()->route('literature-requests.cart', ['group_id' => $group->id])->with('success', $successMsg);
    }

    /**
     * Submit group literature request
     */
    public function submitRequest(Request $request)
    {
        $group = $this->currentGroup($request);
        if (! $group) {
            return redirect()->back()->with('error', __('messages.flash.literature_requests.group_not_found'));
        }

        $month = Carbon::now()->startOfMonth();

        if (Access::isCartLocked(Auth::user(), $group, $month)) {
            return redirect()->back()->with('error', __('messages.locked_after_19th'));
        }

        $litRequest = LiteratureRequest::where('group_id', $group->id)
            ->where('month', $month)
            ->where('type', 'group')
            ->first();

        if (! $litRequest || $litRequest->items()->count() === 0) {
            return redirect()->back()->with('error', __('messages.flash.literature_requests.cart_empty'));
        }

        $isOverride = $litRequest->status === 'submitted';

        $litRequest->update(['status' => 'submitted']);

        if ($group->service_body_id) {
            $sbUsers = User::where('service_body_id', $group->service_body_id)->get();
            if ($sbUsers->isNotEmpty()) {
                Notification::send($sbUsers, new LiteratureRequestStageNotification($litRequest, 'submitted'));
            }
        }

        // Auto-sync accumulated invoice if draft exists
        $this->requests->syncAccumulatedInvoice($group->service_body_id, $month);

        return redirect()->route('literature-requests.cart', ['group_id' => $group->id])->with('success',
            $isOverride ? __('messages.request_overridden_success') : __('messages.request_submitted_success')
        );
    }

    /**
     * Archive with Accordion Hierarchy
     */
    public function archive(Request $request)
    {
        $user = Auth::user();

        $query = LiteratureRequest::with(['group', 'serviceBody', 'items.item']);

        $targetGroupId = $request->input('group_id');

        // Restrictions on who can view what
        if (Access::isLitCommittee($user)) {
            // Super admins and Literature Committee roles see all
            if ($targetGroupId) {
                $query->where('group_id', $targetGroupId);
            }
        } elseif (Access::isServiceBodyStaff($user)) {
            // Service Body roles see requests within their Service Body only
            if (! $user->service_body_id) {
                $query->where('id', 0);
            } else {
                $query->where('service_body_id', $user->service_body_id);
                if ($targetGroupId) {
                    $targetGroup = Group::find($targetGroupId);
                    if ($targetGroup && $targetGroup->service_body_id == $user->service_body_id) {
                        $query->where('group_id', $targetGroupId);
                    } else {
                        $query->where('id', 0); // Empty results for unauthorized access
                    }
                }
            }
        } elseif (Access::seesOwnGroup($user)) {
            // GSR sees only their group requests
            $group = Access::currentGroup($user);
            if ($group) {
                $query->where('group_id', $group->id);
            } else {
                $query->where('id', 0); // Empty results
            }
        } else {
            abort(403);
        }

        $requests = $query->orderBy('month', 'desc')->get();

        // Group by Year, then Month
        $archiveData = [];
        foreach ($requests as $req) {
            $year = $req->month->format('Y');
            $monthName = DateNumberHelper::translatedFormat($req->month, 'F');
            $monthNum = $req->month->format('m');

            $archiveData[$year][$monthNum]['name'] = $monthName;
            $archiveData[$year][$monthNum]['requests'][] = $req;
        }

        return view('literature_requests.archive', compact('archiveData'));
    }

    /**
     * Export Literature Request to PDF (Invoice format)
     */
    public function exportPdf($id)
    {
        $litRequest = LiteratureRequest::with(['group', 'serviceBody', 'items.item'])->findOrFail($id);

        $user = Auth::user();
        // Permission check
        if (! Access::isLitCommittee($user)) {
            if (Access::isServiceBodyStaff($user)) {
                if ($litRequest->service_body_id !== $user->service_body_id) {
                    abort(403);
                }
            } elseif (Access::seesOwnGroup($user)) {
                $group = Access::currentGroup($user);
                if (! $group || $litRequest->group_id !== $group->id) {
                    abort(403);
                }
            } else {
                abort(403);
            }
        }

        $mpdf = MpdfService::create();
        $html = view('literature_requests.invoice_pdf', compact('litRequest'))->render();
        $mpdf->WriteHTML($html);

        $filename = 'literature_request_'.$litRequest->id.'_'.$litRequest->month->format('Y_m').'.pdf';

        return response($mpdf->Output($filename, 'S'), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    private function currentGroup(Request $request): ?Group
    {
        return Access::currentGroup(Auth::user(), $request->input('group_id') ?? $request->input('selected_group_id'));
    }
}
