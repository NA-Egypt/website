<?php

namespace App\Services\LiteratureRequests;

use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\LiteratureRequest;
use App\Models\LiteratureRequestItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Changes to literature requests and their line items. Each public method
 * is one database transaction.
 */
class LiteratureRequestService
{
    /**
     * Replace a request's lines with `[item_id => quantity]` at current
     * selling prices (zero quantities and unknown items are ignored), and
     * recompute its totals.
     *
     * @return array<int, int> The quantities saved, by item id.
     */
    public function replaceItems(LiteratureRequest $request, array $quantities): array
    {
        return DB::transaction(function () use ($request, $quantities) {
            $request->items()->delete();
            $saved = [];

            foreach ($quantities as $itemId => $qty) {
                $qty = intval($qty);
                if ($qty <= 0) {
                    continue;
                }

                $item = InventoryItem::find($itemId);
                if (! $item) {
                    continue;
                }

                LiteratureRequestItem::create([
                    'literature_request_id' => $request->id,
                    'inventory_item_id' => $item->id,
                    'quantity' => $qty,
                    'price' => $item->selling_price,
                    'total' => $qty * $item->selling_price,
                ]);
                $saved[$item->id] = ($saved[$item->id] ?? 0) + $qty;
            }

            $this->refreshTotals($request);

            return $saved;
        });
    }

    /**
     * Rebuild a service body's combined invoice for the month from its
     * groups' submitted carts. An invoice already sent is left alone.
     */
    public function syncAccumulatedInvoice(int|string $serviceBodyId, CarbonInterface $month): ?LiteratureRequest
    {
        return DB::transaction(function () use ($serviceBodyId, $month) {
            $invoice = LiteratureRequest::where('service_body_id', $serviceBodyId)
                ->where('month', $month)
                ->where('type', 'servicebody')
                ->lockForUpdate()
                ->first();

            if ($invoice && $invoice->status !== 'draft') {
                return $invoice;
            }

            $carts = LiteratureRequest::with('items')
                ->where('service_body_id', $serviceBodyId)
                ->where('month', $month)
                ->where('type', 'group')
                ->where('status', 'submitted')
                ->get();

            if ($carts->isEmpty()) {
                if ($invoice) {
                    $invoice->items()->delete();
                    $invoice->update(['total_items_count' => 0, 'total_price' => 0.00]);
                }

                return $invoice;
            }

            $invoice ??= LiteratureRequest::create([
                'service_body_id' => $serviceBodyId,
                'month' => $month,
                'type' => 'servicebody',
                'status' => 'draft',
                'total_items_count' => 0,
                'total_price' => 0.00,
            ]);

            $invoice->items()->delete();

            // One line per item; the price is the first cart's price for it.
            $lines = [];
            foreach ($carts as $cart) {
                foreach ($cart->items as $line) {
                    $lines[$line->inventory_item_id] ??= ['qty' => 0, 'price' => $line->price];
                    $lines[$line->inventory_item_id]['qty'] += $line->quantity;
                }
            }

            foreach ($lines as $itemId => $line) {
                LiteratureRequestItem::create([
                    'literature_request_id' => $invoice->id,
                    'inventory_item_id' => $itemId,
                    'quantity' => $line['qty'],
                    'price' => $line['price'],
                    'total' => $line['qty'] * $line['price'],
                ]);
            }

            $this->refreshTotals($invoice);

            return $invoice;
        });
    }

    /**
     * The literature committee fills a sent invoice: its lines become
     * `$quantities` and the lit stock moves by the difference from what was
     * already sold against this invoice, then it is returned to the service body.
     */
    public function fulfil(LiteratureRequest $invoice, array $quantities, User $user): void
    {
        DB::transaction(function () use ($invoice, $quantities, $user) {
            LiteratureRequest::whereKey($invoice->id)->lockForUpdate()->first();

            $alreadySold = $this->soldQuantities($invoice);
            $newQuantities = $this->replaceItems($invoice, $quantities);

            $sbName = $invoice->serviceBody
                ? ($invoice->serviceBody->ar_name ?: $invoice->serviceBody->en_name)
                : 'Service Body #'.$invoice->service_body_id;

            foreach (array_unique(array_merge(array_keys($alreadySold), array_keys($newQuantities))) as $itemId) {
                $delta = ($newQuantities[$itemId] ?? 0) - ($alreadySold[$itemId] ?? 0);
                if ($delta === 0) {
                    continue;
                }

                $item = InventoryItem::lockForUpdate()->find($itemId);
                if (! $item) {
                    continue;
                }

                if ($delta > 0) {
                    // Never below zero; the sale is still recorded in full.
                    $item->lit_quantity = max(0, (int) $item->lit_quantity - $delta);
                    $item->save();
                } else {
                    $item->increment('lit_quantity', -$delta);
                }

                InventoryTransaction::create([
                    'inventory_item_id' => $item->id,
                    'user_id' => $user->id,
                    'type' => $delta > 0 ? 'lit_sale' : 'lit_sale_adjustment',
                    'source_location' => 'lit',
                    'quantity' => abs($delta),
                    'notes' => $delta > 0
                        ? "Sold to {$sbName} ".$this->saleReference($invoice)
                        : "Restored from adjusted sale for {$sbName} ".$this->saleReference($invoice),
                    'status' => 'active',
                ]);
            }

            $invoice->update(['status' => 'returned_by_committee']);
        });
    }

    /**
     * Units already taken from lit stock for this invoice, by item id, from
     * its sale and adjustment entries in the stock ledger. Using the ledger
     * rather than the invoice status keeps re-sent invoices from being sold twice.
     *
     * @return array<int, int>
     */
    public function soldQuantities(LiteratureRequest $invoice): array
    {
        $sold = [];
        $entries = InventoryTransaction::whereIn('type', ['lit_sale', 'lit_sale_adjustment'])
            ->where('notes', 'like', '%'.$this->saleReference($invoice))
            ->get(['inventory_item_id', 'type', 'quantity']);

        foreach ($entries as $entry) {
            $sign = $entry->type === 'lit_sale' ? 1 : -1;
            $sold[$entry->inventory_item_id] = ($sold[$entry->inventory_item_id] ?? 0) + $sign * (int) $entry->quantity;
        }

        return array_filter($sold);
    }

    private function saleReference(LiteratureRequest $invoice): string
    {
        return "(Request #{$invoice->id})";
    }

    private function refreshTotals(LiteratureRequest $request): void
    {
        $request->update([
            'total_items_count' => $request->items()->sum('quantity'),
            'total_price' => $request->items()->sum('total'),
        ]);
    }
}
