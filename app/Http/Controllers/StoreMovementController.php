<?php

namespace App\Http\Controllers;

use App\Exceptions\UserFacingException;
use App\Http\Controllers\Concerns\RespondsWithStoreState;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Services\StockMovementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Store stock movements: receiving, transfers to and returns from the
 * literature room, damage, and cancelling a wrong receive.
 */
class StoreMovementController extends Controller implements HasMiddleware
{
    use RespondsWithStoreState;

    public function __construct(private StockMovementService $movements) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage store'),
        ];
    }

    public function receive(Request $request, InventoryItem $item)
    {
        $fields = $this->validateSingle($request);

        $result = $this->move($request, [$this->movement($item, 'receive', $fields['quantity'])], $fields['notes'] ?? null);
        if (! is_array($result)) {
            return $result;
        }

        return $this->stockSuccess($request, __('messages.stock_received_success'), $item, ['transaction_id' => $result[0]->id]);
    }

    public function transfer(Request $request, InventoryItem $item)
    {
        $fields = $this->validateSingle($request);

        $result = $this->move($request, [$this->movement($item, 'transfer_to_lit', $fields['quantity'])], $fields['notes'] ?? null);

        return is_array($result) ? $this->stockSuccess($request, __('messages.transfer_success'), $item) : $result;
    }

    public function returnStock(Request $request, InventoryItem $item)
    {
        $fields = $this->validateSingle($request);

        $result = $this->move($request, [$this->movement($item, 'return_from_lit', $fields['quantity'])], $fields['notes'] ?? null);

        return is_array($result) ? $this->stockSuccess($request, __('messages.return_success'), $item) : $result;
    }

    public function markDamaged(Request $request, InventoryItem $item)
    {
        $fields = $request->validate([
            'quantity' => 'required|integer|min:1',
            'source' => 'nullable|string|in:store,lit',
            'notes' => 'required|string|max:500',
        ]);

        $movement = $this->movement($item, 'damaged', $fields['quantity']) + ['source' => $fields['source'] ?? 'store'];
        $result = $this->move($request, [$movement], $fields['notes']);

        return is_array($result) ? $this->stockSuccess($request, __('messages.damaged_recorded_success'), $item) : $result;
    }

    public function cancelWrongReceive(Request $request, InventoryItem $item)
    {
        $fields = $request->validate([
            'transaction_id' => 'nullable|integer|exists:inventory_transactions,id',
            'notes' => 'nullable|string|max:500',
        ]);

        $fail = function (string $message, int $status = 422) use ($request) {
            return $this->wantsJsonResponse($request)
                ? response()->json(['success' => false, 'message' => $message], $status)
                : redirect()->back()->with('error', $message);
        };

        if (! empty($fields['transaction_id'])) {
            $tx = InventoryTransaction::where('id', $fields['transaction_id'])
                ->where('inventory_item_id', $item->id)
                ->where('type', 'receive')
                ->first();
        } else {
            $tx = $item->lastActiveReceiveTransaction()->first();
        }

        if (! $tx || $tx->status === 'cancelled') {
            return $fail(__('messages.no_active_receive_to_cancel'));
        }

        if ($item->store_quantity < $tx->quantity) {
            return $fail(__('messages.cannot_cancel_receive_insufficient_store', ['qty' => $tx->quantity, 'available' => $item->store_quantity]));
        }

        $reason = ! empty($fields['notes']) ? $fields['notes'] : __('messages.wrong_receive_entry_default_note');

        try {
            $cancelLog = DB::transaction(function () use ($item, $tx, $reason) {
                $item->decrement('store_quantity', $tx->quantity);

                $tx->update([
                    'status' => 'cancelled',
                    'cancelled_by' => Auth::id(),
                    'cancelled_at' => now(),
                ]);

                return InventoryTransaction::create([
                    'inventory_item_id' => $item->id,
                    'user_id' => Auth::id(),
                    'type' => 'receive_cancelled',
                    'source_location' => 'store',
                    'quantity' => $tx->quantity,
                    'notes' => __('messages.wrong_receive_cancelled_log', [
                        'id' => $tx->id,
                        'qty' => $tx->quantity,
                        'notes' => $reason,
                    ]),
                    'status' => 'active',
                    'reference_transaction_id' => $tx->id,
                ]);
            });
        } catch (UserFacingException $e) {
            return $fail($e->getMessage(), $e->statusCode);
        } catch (\Exception $e) {
            report($e);

            return $fail(__('errors.generic'), 500);
        }

        $msg = __('messages.wrong_receive_cancelled_success', ['qty' => $tx->quantity]);

        if ($this->wantsJsonResponse($request)) {
            return $this->stockSuccess($request, $msg, $item, [
                'cancelled_transaction_id' => $tx->id,
                'cancellation_log_id' => $cancelLog->id,
                'reversed_quantity' => $tx->quantity,
                'start_new_receive_item_id' => $item->id,
            ]);
        }

        return redirect()->route('store.index')
            ->with('success', $msg)
            ->with('start_receive_item_id', $item->id);
    }

    public function bulkReceive(Request $request)
    {
        return $this->bulk($request, 'receive');
    }

    public function bulkTransfer(Request $request)
    {
        return $this->bulk($request, 'transfer_to_lit');
    }

    public function bulkReturn(Request $request)
    {
        return $this->bulk($request, 'return_from_lit');
    }

    public function batchMovement(Request $request)
    {
        $fields = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|exists:inventory_items,id',
            'items.*.type' => 'required|string|in:'.implode(',', StockMovementService::TYPES),
            'items.*.quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string|max:255',
        ]);

        $movements = array_map(
            fn (array $row) => ['item_id' => $row['id'], 'type' => $row['type'], 'quantity' => $row['quantity']],
            $fields['items']
        );

        $notes = $fields['notes'] ?? null;
        $result = $this->move($request, $movements, $notes, $notes ?: __('messages.batch_movement_transaction'), nameItemInErrors: true);
        if (! is_array($result)) {
            return $result;
        }

        return $this->stockSuccess($request, __('messages.batch_movement_success', ['count' => count($result)]));
    }

    /**
     * The bulk forms post `quantities[item_id] => qty`; rows with 0 are ignored.
     */
    private function bulk(Request $request, string $type)
    {
        $fields = $request->validate([
            'quantities' => 'required|array',
            'quantities.*' => 'nullable|integer|min:0',
            'notes' => 'nullable|string|max:255',
        ]);

        $movements = [];
        foreach ($fields['quantities'] as $itemId => $qty) {
            if ($qty > 0) {
                $movements[] = ['item_id' => $itemId, 'type' => $type, 'quantity' => $qty];
            }
        }

        $result = $this->move($request, $movements, $fields['notes'] ?? null);
        if (! is_array($result)) {
            return $result;
        }

        if ($result === []) {
            return $this->stockError($request, __('messages.no_items_selected'));
        }

        return $this->stockSuccess($request, __('messages.bulk_operation_success'));
    }

    /**
     * @return list<InventoryTransaction>|JsonResponse|RedirectResponse
     */
    private function move(Request $request, array $movements, ?string $notes, ?string $logNote = null, bool $nameItemInErrors = false): array|JsonResponse|RedirectResponse
    {
        try {
            return $this->movements->apply($movements, (int) Auth::id(), $notes, $logNote, $nameItemInErrors);
        } catch (UserFacingException $e) {
            return $this->stockError($request, $e->getMessage(), $e->statusCode);
        } catch (\Exception $e) {
            report($e);

            return $this->stockError($request, __('errors.generic'), 500);
        }
    }

    private function movement(InventoryItem $item, string $type, int|string $quantity): array
    {
        return ['item_id' => $item->id, 'type' => $type, 'quantity' => (int) $quantity];
    }

    private function validateSingle(Request $request): array
    {
        return $request->validate([
            'quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string|max:255',
        ]);
    }
}
