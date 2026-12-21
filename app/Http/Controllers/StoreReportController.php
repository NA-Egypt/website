<?php

namespace App\Http\Controllers;

use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Services\MpdfService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * Store reports: the movement log and its PDF/CSV exports.
 */
class StoreReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage store'),
        ];
    }

    public function reports(Request $request)
    {
        $query = InventoryTransaction::with(['item', 'user']);

        if ($request->filled('type')) {
            if ($request->type === 'transfer_to_lit') {
                $query->whereIn('type', ['transfer_to_lit', 'transfer']);
            } else {
                $query->where('type', $request->type);
            }
        }

        if ($request->filled('item_id')) {
            $query->where('inventory_item_id', $request->item_id);
        }

        if ($request->filled('category')) {
            $query->whereHas('item', function ($q) use ($request) {
                $q->where('category', $request->category);
            });
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $transactions = $query->orderBy('created_at', 'desc')->get();

        $itemsQuery = InventoryItem::query();
        if ($request->filled('category')) {
            $itemsQuery->where('category', $request->category);
        }
        if ($request->filled('item_id')) {
            $itemsQuery->where('id', $request->item_id);
        }
        $items = $itemsQuery->orderBy('name')->get();

        // Calculate transaction report summary metrics
        $totalTransactions = $transactions->count();
        $totalReceivedQty = $transactions
            ->where('type', 'receive')
            ->filter(fn ($t) => ($t->status ?? 'active') !== 'cancelled')
            ->sum('quantity');
        $totalTransferredQty = $transactions->whereIn('type', ['transfer_to_lit', 'transfer'])->sum('quantity');
        $totalDamagedQty = $transactions->where('type', 'damaged')->sum('quantity');
        $totalTransactionValuation = $transactions
            ->filter(fn ($t) => ($t->status ?? 'active') !== 'cancelled')
            ->sum(function ($t) {
                return $t->quantity * ($t->item->selling_price ?? 0);
            });

        // Item stock metrics
        $totalItems = $items->count();
        $totalStoreStock = $items->sum('store_quantity');
        $totalLitStock = $items->sum('lit_quantity');
        $totalDamagedStock = $items->sum('damaged_quantity');
        $totalValuation = $items->sum(function ($item) {
            return ($item->store_quantity + $item->lit_quantity) * $item->selling_price;
        });

        $totalReturnedQty = $transactions->where('type', 'return_from_lit')->sum('quantity');

        // Stock distribution by category
        $categoryBreakdown = $items->groupBy('category')->map(function ($catItems, $catName) {
            $store = $catItems->sum('store_quantity');
            $lit = $catItems->sum('lit_quantity');
            $total = $store + $lit;
            $valuation = $catItems->sum(function ($item) {
                return ($item->store_quantity + $item->lit_quantity) * $item->selling_price;
            });

            return [
                'name' => $catName,
                'count' => $catItems->count(),
                'store_quantity' => $store,
                'lit_quantity' => $lit,
                'total_quantity' => $total,
                'valuation' => $valuation,
            ];
        });

        return view('store.reports', compact(
            'transactions', 'items', 'totalItems', 'totalStoreStock', 'totalLitStock', 'totalDamagedStock', 'totalValuation',
            'totalTransactions', 'totalReceivedQty', 'totalTransferredQty', 'totalReturnedQty', 'totalDamagedQty', 'totalTransactionValuation',
            'categoryBreakdown'
        ));
    }

    public function exportPdf(Request $request)
    {
        $query = InventoryTransaction::with(['item', 'user']);

        if ($request->filled('type')) {
            if ($request->type === 'transfer_to_lit') {
                $query->whereIn('type', ['transfer_to_lit', 'transfer']);
            } else {
                $query->where('type', $request->type);
            }
        }

        if ($request->filled('item_id')) {
            $query->where('inventory_item_id', $request->item_id);
        }

        if ($request->filled('category')) {
            $query->whereHas('item', function ($q) use ($request) {
                $q->where('category', $request->category);
            });
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $transactions = $query->orderBy('created_at', 'desc')->get();

        $itemsQuery = InventoryItem::query();
        if ($request->filled('category')) {
            $itemsQuery->where('category', $request->category);
        }
        if ($request->filled('item_id')) {
            $itemsQuery->where('id', $request->item_id);
        }
        $items = $itemsQuery->orderBy('name')->get();

        $totalValuation = $items->sum(function ($item) {
            return ($item->store_quantity + $item->lit_quantity) * $item->selling_price;
        });

        $totalQty = $transactions->sum('quantity');
        $totalValue = $transactions->sum(function ($t) {
            return $t->quantity * ($t->item->selling_price ?? 0);
        });

        $mpdf = MpdfService::create();
        $html = view('store.pdf', compact('transactions', 'items', 'totalValuation', 'totalQty', 'totalValue'))->render();
        $mpdf->WriteHTML($html);

        $filename = 'inventory_report_'.date('Ymd_His').'.pdf';

        return response($mpdf->Output($filename, 'S'), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    public function exportCsv(Request $request)
    {
        $query = InventoryTransaction::with(['item', 'user']);

        if ($request->filled('type')) {
            if ($request->type === 'transfer_to_lit') {
                $query->whereIn('type', ['transfer_to_lit', 'transfer']);
            } else {
                $query->where('type', $request->type);
            }
        }

        if ($request->filled('item_id')) {
            $query->where('inventory_item_id', $request->item_id);
        }

        if ($request->filled('category')) {
            $query->whereHas('item', function ($q) use ($request) {
                $q->where('category', $request->category);
            });
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $transactions = $query->orderBy('created_at', 'desc')->get();

        $headers = [
            'Content-type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename=inventory_transactions_'.date('Ymd_His').'.csv',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $columns = ['ID', 'Date', 'Item Name', 'Transaction Type', 'Quantity', 'Unit Price (EGP)', 'Total Value (EGP)', 'User', 'Notes'];

        $totalQty = $transactions->sum('quantity');
        $totalValue = $transactions->sum(function ($t) {
            return $t->quantity * ($t->item->selling_price ?? 0);
        });

        $callback = function () use ($transactions, $columns, $totalQty, $totalValue) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($transactions as $t) {
                fputcsv($file, [
                    $t->id,
                    $t->created_at->format('Y-m-d H:i:s'),
                    $t->item->store_display_name ?? 'Deleted Item',
                    ucwords(str_replace('_', ' ', $t->type)),
                    $t->quantity,
                    $t->item->selling_price ?? 0,
                    $t->quantity * ($t->item->selling_price ?? 0),
                    $t->user->name ?? 'System',
                    $t->notes ?? '',
                ]);
            }

            fputcsv($file, [
                'Total',
                '',
                '',
                '',
                $totalQty,
                '',
                $totalValue,
                '',
                '',
            ]);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
