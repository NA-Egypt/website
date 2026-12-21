<?php

namespace App\Http\Controllers;

use App\Exceptions\UserFacingException;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\StocktakingSession;
use App\Services\InventoryLedgerService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;

class StoreController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage store'),
        ];
    }

    public function index(Request $request)
    {
        $query = InventoryItem::with(['damagedTransactions.user', 'lastActiveReceiveTransaction.user']);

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

        if ($request->boolean('low_stock')) {
            $query->where('store_quantity', '<=', 5);
        }

        $sortColumn = in_array($request->input('sort'), ['name', 'selling_price', 'store_quantity', 'lit_quantity', 'damaged_quantity']) ? $request->input('sort') : 'name';
        $sortDirection = strtolower($request->input('direction')) === 'desc' ? 'desc' : 'asc';

        $items = $query->orderBy($sortColumn, $sortDirection)->paginate(15)->withQueryString();
        $activeStocktaking = StocktakingSession::getActiveSession();

        $ledgerService = app(InventoryLedgerService::class);
        $allItemsQuery = InventoryItem::with(['damagedTransactions.user', 'lastActiveReceiveTransaction.user'])->orderBy('name');
        if ($request->filled('category')) {
            $allItemsQuery->where('category', $request->category);
        }

        $allItems = $allItemsQuery->get()->map(function ($item) use ($ledgerService) {
            return $ledgerService->formatItemForLiveState($item);
        });

        $lowStockCount = InventoryItem::where('store_quantity', '<=', 5)->count();
        $totalStoreStock = (int) InventoryItem::sum('store_quantity');
        $totalLitStock = (int) InventoryItem::sum('lit_quantity');
        $totalDamagedStock = (int) InventoryItem::sum('damaged_quantity');

        return view('store.index', compact(
            'items',
            'activeStocktaking',
            'allItems',
            'lowStockCount',
            'totalStoreStock',
            'totalLitStock',
            'totalDamagedStock'
        ));
    }

    public function liveState()
    {
        return response()->json([
            'success' => true,
            'live_state' => app(InventoryLedgerService::class)->getLiveInventoryState(),
        ]);
    }

    public function store(Request $request)
    {
        $fields = $request->validate([
            'name' => 'required|string|max:255',
            'name_en' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'selling_price' => 'required|numeric|min:0',
            'initial_store_quantity' => 'nullable|integer|min:0',
            'category' => 'required|string|in:'.implode(',', InventoryItem::CATEGORIES),
        ]);

        $item = InventoryItem::create([
            'name' => $fields['name'],
            'name_en' => $fields['name_en'] ?? null,
            'description' => $fields['description'] ?? null,
            'selling_price' => $fields['selling_price'],
            'store_quantity' => $fields['initial_store_quantity'] ?? 0,
            'damaged_quantity' => 0,
            'category' => $fields['category'],
        ]);

        if (($fields['initial_store_quantity'] ?? 0) > 0) {
            InventoryTransaction::create([
                'inventory_item_id' => $item->id,
                'user_id' => Auth::id(),
                'type' => 'receive',
                'source_location' => 'store',
                'quantity' => $fields['initial_store_quantity'],
                'notes' => __('messages.initial_stock_creation'),
                'status' => 'active',
            ]);
        }

        if ($request->wantsJson() || $request->ajax()) {
            $ledgerService = app(InventoryLedgerService::class);

            return response()->json([
                'success' => true,
                'message' => __('messages.item_created_success'),
                'item' => $ledgerService->formatItemForLiveState($item->fresh()),
                'live_state' => $ledgerService->getLiveInventoryState(),
            ], 201);
        }

        return redirect()->route('store.index')->with('success', __('messages.item_created_success'));
    }

    public function update(Request $request, InventoryItem $item)
    {
        $fields = $request->validate([
            'name' => 'required|string|max:255',
            'name_en' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'selling_price' => 'required|numeric|min:0',
            'category' => 'required|string|in:'.implode(',', InventoryItem::CATEGORIES),
        ]);

        $item->update($fields);

        if ($request->wantsJson() || $request->ajax()) {
            $ledgerService = app(InventoryLedgerService::class);

            return response()->json([
                'success' => true,
                'message' => __('messages.item_updated_success'),
                'item' => $ledgerService->formatItemForLiveState($item->fresh()),
                'live_state' => $ledgerService->getLiveInventoryState(),
            ]);
        }

        return redirect()->route('store.index')->with('success', __('messages.item_updated_success'));
    }

    public function inlineUpdate(Request $request, InventoryItem $item)
    {
        $user = Auth::user();
        $canEditPrice = $user->hasRole('super admin') || $user->hasRole('Lit User') || $user->hasRole('Committees') || $user->can('view lit inventory');

        $request->validate([
            'selling_price' => 'nullable|numeric|min:0',
            'receive_qty' => 'nullable|integer|min:0',
            'transfer_qty' => 'nullable|integer|min:0',
        ]);

        $messages = [];

        // 1. Update selling_price if provided and allowed
        if ($request->filled('selling_price')) {
            $newPrice = (float) $request->input('selling_price');
            if ($newPrice != (float) $item->selling_price) {
                if (! $canEditPrice) {
                    return response()->json([
                        'success' => false,
                        'message' => __('messages.unauthorized_price_edit'),
                    ], 403);
                }
                $item->selling_price = $newPrice;
                $item->save();
                $messages[] = __('messages.price_updated');
            }
        }

        // 2. Process Receive stock
        $receiveQty = (int) $request->input('receive_qty', 0);
        if ($receiveQty > 0) {
            $item->increment('store_quantity', $receiveQty);
            InventoryTransaction::create([
                'inventory_item_id' => $item->id,
                'user_id' => Auth::id(),
                'type' => 'receive',
                'source_location' => 'store',
                'quantity' => $receiveQty,
                'notes' => __('messages.inline_receive'),
                'status' => 'active',
            ]);
            $messages[] = __('messages.stock_received');
        }

        // 3. Process Transfer stock to Lit
        $transferQty = (int) $request->input('transfer_qty', 0);
        if ($transferQty > 0) {
            $item->refresh();
            if ($item->store_quantity < $transferQty) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.insufficient_store_stock'),
                ], 422);
            }
            $item->decrement('store_quantity', $transferQty);
            $item->increment('lit_quantity', $transferQty);
            InventoryTransaction::create([
                'inventory_item_id' => $item->id,
                'user_id' => Auth::id(),
                'type' => 'transfer_to_lit',
                'source_location' => 'store',
                'quantity' => $transferQty,
                'notes' => __('messages.inline_transfer'),
                'status' => 'active',
            ]);
            app(InventoryLedgerService::class)->createTransferSlip([
                [
                    'inventory_item_id' => $item->id,
                    'quantity' => $transferQty,
                    'unit_price' => $item->selling_price,
                ],
            ], Auth::id(), __('messages.inline_transfer'));
            $messages[] = __('messages.stock_transferred_to_lit');
        }

        $item->refresh();
        $ledgerService = app(InventoryLedgerService::class);
        $liveState = $ledgerService->getLiveInventoryState();

        return response()->json([
            'success' => true,
            'message' => count($messages) > 0 ? implode(', ', $messages) : __('messages.no_changes_made'),
            'item' => $ledgerService->formatItemForLiveState($item),
            'total_store_stock' => $liveState['totals']['store_stock'],
            'total_lit_stock' => $liveState['totals']['lit_stock'],
            'total_damaged_stock' => $liveState['totals']['damaged_stock'],
            'low_stock_count' => $liveState['totals']['low_stock_count'],
            'live_state' => $liveState,
        ]);
    }

    public function bulkInlineUpdate(Request $request)
    {
        $user = Auth::user();
        $canEditPrice = $user->hasRole('super admin') || $user->hasRole('Lit User') || $user->hasRole('Committees') || $user->can('view lit inventory');

        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|exists:inventory_items,id',
            'items.*.selling_price' => 'nullable|numeric|min:0',
            'items.*.receive_qty' => 'nullable|integer|min:0',
            'items.*.transfer_qty' => 'nullable|integer|min:0',
        ]);

        $updatedItems = [];
        $ledgerService = app(InventoryLedgerService::class);
        $slipItems = [];

        \DB::beginTransaction();
        try {
            foreach ($request->items as $row) {
                $item = InventoryItem::find($row['id']);
                if (! $item) {
                    continue;
                }

                // Price update
                if (isset($row['selling_price']) && $row['selling_price'] !== null && (float) $row['selling_price'] != (float) $item->selling_price) {
                    if (! $canEditPrice) {
                        \DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => __('messages.unauthorized_price_edit_item', ['name' => $item->name]),
                        ], 403);
                    }
                    $item->selling_price = (float) $row['selling_price'];
                    $item->save();
                }

                // Receive stock
                $receiveQty = (int) ($row['receive_qty'] ?? 0);
                if ($receiveQty > 0) {
                    $item->increment('store_quantity', $receiveQty);
                    InventoryTransaction::create([
                        'inventory_item_id' => $item->id,
                        'user_id' => Auth::id(),
                        'type' => 'receive',
                        'source_location' => 'store',
                        'quantity' => $receiveQty,
                        'notes' => __('messages.bulk_inline_receive'),
                        'status' => 'active',
                    ]);
                }

                // Transfer stock
                $transferQty = (int) ($row['transfer_qty'] ?? 0);
                if ($transferQty > 0) {
                    $item->refresh();
                    if ($item->store_quantity < $transferQty) {
                        \DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => __('messages.insufficient_store_stock_item', ['name' => $item->store_display_name]),
                        ], 422);
                    }
                    $item->decrement('store_quantity', $transferQty);
                    $item->increment('lit_quantity', $transferQty);
                    InventoryTransaction::create([
                        'inventory_item_id' => $item->id,
                        'user_id' => Auth::id(),
                        'type' => 'transfer_to_lit',
                        'source_location' => 'store',
                        'quantity' => $transferQty,
                        'notes' => __('messages.bulk_inline_transfer'),
                        'status' => 'active',
                    ]);
                    $slipItems[] = [
                        'inventory_item_id' => $item->id,
                        'quantity' => $transferQty,
                        'unit_price' => $item->selling_price,
                    ];
                }

                $item->refresh();
                $updatedItems[] = $ledgerService->formatItemForLiveState($item);
            }

            if (! empty($slipItems)) {
                $ledgerService->createTransferSlip($slipItems, Auth::id(), __('messages.bulk_inline_transfer'));
            }

            \DB::commit();
        } catch (UserFacingException $e) {
            \DB::rollBack();

            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->statusCode);
        } catch (\Exception $e) {
            \DB::rollBack();
            report($e);

            return response()->json(['success' => false, 'message' => __('errors.generic')], 500);
        }

        $liveState = $ledgerService->getLiveInventoryState();

        return response()->json([
            'success' => true,
            'message' => __('messages.bulk_update_success'),
            'updated_items' => $updatedItems,
            'total_store_stock' => $liveState['totals']['store_stock'],
            'total_lit_stock' => $liveState['totals']['lit_stock'],
            'total_damaged_stock' => $liveState['totals']['damaged_stock'],
            'low_stock_count' => $liveState['totals']['low_stock_count'],
            'live_state' => $liveState,
        ]);
    }

    public function destroy(Request $request, InventoryItem $item)
    {
        $deletedId = $item->id;
        $item->delete();

        $undoUrl = route('store.restore', $deletedId);
        if ($request->hasSession()) {
            $request->session()->flash('undo_url', $undoUrl);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => __('messages.item_deleted_success'),
                'deleted_id' => $deletedId,
                'undo_url' => $undoUrl,
                'live_state' => app(InventoryLedgerService::class)->getLiveInventoryState(),
            ]);
        }

        return redirect()->route('store.index')
            ->with('success', __('messages.item_deleted_success'))
            ->with('undo_url', $undoUrl);
    }

    public function restore(Request $request, $id)
    {
        $item = InventoryItem::withTrashed()->findOrFail($id);
        $item->restore();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => __('messages.flash.undo.restored_success'),
                'live_state' => app(InventoryLedgerService::class)->getLiveInventoryState(),
            ]);
        }

        return redirect()->route('store.index')->with('success', __('messages.flash.undo.restored_success'));
    }

    public function bulkDestroy(Request $request)
    {
        $fields = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer|exists:inventory_items,id',
        ]);

        InventoryItem::whereIn('id', $fields['ids'])->delete();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => __('messages.item_deleted_success'),
                'deleted_ids' => $fields['ids'],
                'live_state' => app(InventoryLedgerService::class)->getLiveInventoryState(),
            ]);
        }

        return redirect()->route('store.index')->with('success', __('messages.item_deleted_success'));
    }
}
