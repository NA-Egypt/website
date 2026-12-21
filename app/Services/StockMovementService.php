<?php

namespace App\Services;

use App\Exceptions\UserFacingException;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Moves stock between the store, the literature room (lit) and the damaged
 * count. A call either applies every movement, with its log entries and
 * slips, or none of them: stock is checked under a row lock inside one
 * database transaction, so concurrent requests cannot drive stock negative.
 */
class StockMovementService
{
    public const TYPES = ['receive', 'transfer_to_lit', 'return_from_lit', 'damaged'];

    public function __construct(private InventoryLedgerService $ledger) {}

    /**
     * @param  list<array{item_id: int|string, type: string, quantity: int|string, source?: string}>  $movements
     *                                                                                                            `source` is 'store' or 'lit' and only used for 'damaged' (default 'store').
     * @param  string|null  $notes  Notes for the transfer/return slips, and for each log entry unless $logNote is given.
     * @param  bool  $nameItemInErrors  Name the short item in the error message.
     * @return list<InventoryTransaction> The log entries created, in order. Movements for items that no longer exist are skipped.
     *
     * @throws UserFacingException when an item lacks the stock to move (nothing is changed).
     */
    public function apply(array $movements, int $userId, ?string $notes = null, ?string $logNote = null, bool $nameItemInErrors = false): array
    {
        return DB::transaction(function () use ($movements, $userId, $notes, $logNote, $nameItemInErrors) {
            $transactions = [];
            $transferSlip = [];
            $returnSlip = [];

            foreach ($movements as $movement) {
                $item = InventoryItem::lockForUpdate()->find($movement['item_id']);
                if (! $item) {
                    continue;
                }

                $type = $movement['type'];
                $qty = (int) $movement['quantity'];

                [$from, $to] = match ($type) {
                    'receive' => [null, 'store'],
                    'transfer_to_lit' => ['store', 'lit'],
                    'return_from_lit' => ['lit', 'store'],
                    'damaged' => [($movement['source'] ?? 'store') === 'lit' ? 'lit' : 'store', 'damaged'],
                    default => throw new \InvalidArgumentException("Unknown stock movement type: {$type}"),
                };

                if ($from !== null) {
                    $this->ensureStock($item, $from, $qty, $nameItemInErrors);
                    $item->decrement("{$from}_quantity", $qty);
                }
                $item->increment("{$to}_quantity", $qty);

                $transactions[] = InventoryTransaction::create([
                    'inventory_item_id' => $item->id,
                    'user_id' => $userId,
                    'type' => $type,
                    'source_location' => $from ?? 'store',
                    'quantity' => $qty,
                    'notes' => $logNote ?? $notes,
                    'status' => 'active',
                ]);

                $slipLine = ['inventory_item_id' => $item->id, 'quantity' => $qty, 'unit_price' => $item->selling_price];
                if ($type === 'transfer_to_lit') {
                    $transferSlip[] = $slipLine;
                } elseif ($type === 'return_from_lit') {
                    $returnSlip[] = $slipLine;
                }
            }

            if ($transferSlip) {
                $this->ledger->createTransferSlip($transferSlip, $userId, $notes);
            }
            if ($returnSlip) {
                $this->ledger->createReturnSlip($returnSlip, $userId, $notes);
            }

            return $transactions;
        });
    }

    private function ensureStock(InventoryItem $item, string $location, int $qty, bool $nameItem): void
    {
        if ($item->{"{$location}_quantity"} >= $qty) {
            return;
        }

        $message = $nameItem
            ? __("messages.insufficient_{$location}_stock_item", ['name' => $item->store_display_name])
            : __("messages.insufficient_{$location}_stock");

        throw new UserFacingException($message, 'insufficient_stock');
    }
}
