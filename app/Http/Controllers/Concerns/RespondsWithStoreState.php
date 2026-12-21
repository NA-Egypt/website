<?php

namespace App\Http\Controllers\Concerns;

use App\Models\InventoryItem;
use App\Services\InventoryLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Store and lit screens post either by AJAX (and expect the refreshed live
 * inventory state back) or as a plain form (and expect a redirect).
 */
trait RespondsWithStoreState
{
    protected function wantsJsonResponse(Request $request): bool
    {
        return $request->wantsJson() || $request->ajax();
    }

    protected function stockSuccess(Request $request, string $message, ?InventoryItem $item = null, array $extra = [], string $route = 'store.index'): JsonResponse|RedirectResponse
    {
        if (! $this->wantsJsonResponse($request)) {
            return redirect()->route($route)->with('success', $message);
        }

        $ledger = app(InventoryLedgerService::class);
        $data = ['success' => true, 'message' => $message] + $extra;
        if ($item) {
            $data['item'] = $ledger->formatItemForLiveState($item->fresh());
        }
        $data['live_state'] = $ledger->getLiveInventoryState();

        return response()->json($data);
    }

    protected function stockError(Request $request, string $message, int $status = 422, string $route = 'store.index'): JsonResponse|RedirectResponse
    {
        if ($this->wantsJsonResponse($request)) {
            return response()->json(['success' => false, 'message' => $message], $status);
        }

        return redirect()->route($route)->with('error', $message);
    }
}
