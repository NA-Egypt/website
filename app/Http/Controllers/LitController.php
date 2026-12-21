<?php

namespace App\Http\Controllers;

use App\Exceptions\UserFacingException;
use App\Http\Controllers\Concerns\RespondsWithStoreState;
use App\Models\InventoryItem;
use App\Services\InventoryLedgerService;
use App\Services\StockMovementService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;

class LitController extends Controller implements HasMiddleware
{
    use RespondsWithStoreState;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:view lit inventory'),
        ];
    }

    public function index(Request $request)
    {
        $query = InventoryItem::with(['damagedTransactions.user']);

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%'.$request->search.'%')
                    ->orWhere('name_en', 'like', '%'.$request->search.'%')
                    ->orWhere('description', 'like', '%'.$request->search.'%');
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        $items = $query->orderBy('name')->get();
        $ledgerService = app(InventoryLedgerService::class);
        $salesByItem = $ledgerService->getMonthlySalesByItem(Carbon::now());
        $totalSoldThisMonth = array_sum($salesByItem);

        return view('lit.index', compact('items', 'salesByItem', 'totalSoldThisMonth'));
    }

    public function markDamaged(Request $request, InventoryItem $item, StockMovementService $movements)
    {
        $fields = $request->validate([
            'quantity' => 'required|integer|min:1',
            'notes' => 'required|string|max:500',
        ]);

        try {
            $movements->apply(
                [['item_id' => $item->id, 'type' => 'damaged', 'quantity' => (int) $fields['quantity'], 'source' => 'lit']],
                (int) Auth::id(),
                $fields['notes']
            );
        } catch (UserFacingException $e) {
            return $this->stockError($request, $e->getMessage(), $e->statusCode, 'lit.index');
        }

        return $this->stockSuccess($request, __('messages.damaged_recorded_success'), $item, route: 'lit.index');
    }
}
