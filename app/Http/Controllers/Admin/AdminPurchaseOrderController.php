<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Support\AuditLogger;

class AdminPurchaseOrderController extends Controller
{
    public function index()
    {
        $purchaseOrders = PurchaseOrder::with('supplier')
            ->withCount('items')
            ->latest('purchase_order_id')
            ->paginate(10);

        return view('admin.purchase_orders.index', compact('purchaseOrders'));
    }

    public function create()
    {
        $suppliers = Supplier::orderBy('company_name')->get();
        $products = Product::where('status', 'Active')
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get();

        return view('admin.purchase_orders.create', compact('suppliers', 'products'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'supp_id' => 'required|exists:suppliers,supp_id',
            'order_date' => 'required|date',
            'expected_date' => 'nullable|date|after_or_equal:order_date',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.prod_id' => 'required|distinct|exists:products,prod_id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_cost' => 'required|numeric|min:0',
        ]);

        $purchaseOrder = DB::transaction(function () use ($validated) {
            $purchaseOrder = PurchaseOrder::create([
                'supp_id' => $validated['supp_id'],
                'order_date' => $validated['order_date'],
                'expected_date' => $validated['expected_date'] ?? null,
                'status' => 'Ordered',
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($validated['items'] as $item) {
                $belongsToSupplier = Product::where('prod_id', $item['prod_id'])
                    ->where('supp_id', $validated['supp_id'])
                    ->where('status', 'Active')
                    ->whereNull('archived_at')
                    ->exists();

                if (! $belongsToSupplier) {
                    throw ValidationException::withMessages([
                        'items' => 'Every product on a purchase order must be active and belong to its selected supplier.',
                    ]);
                }

                $purchaseOrder->items()->create($item);
            }

            AuditLogger::record(
                'purchase_order.created',
                'Purchase Order',
                $purchaseOrder->purchase_order_id,
                "Purchase order {$purchaseOrder->po_number} created.",
                ['item_count' => count($validated['items']), 'supplier_id' => $purchaseOrder->supp_id]
            );

            return $purchaseOrder;
        });

        return redirect()->route('admin.purchase-orders.show', $purchaseOrder)
            ->with('success', 'Purchase order created.');
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['supplier', 'items.product']);

        return view('admin.purchase_orders.show', compact('purchaseOrder'));
    }

    public function receive(Request $request, PurchaseOrder $purchaseOrder)
    {
        $validated = $request->validate([
            'received' => 'required|array',
            'received.*' => 'nullable|numeric|min:0',
        ]);

        DB::transaction(function () use ($validated, $purchaseOrder) {
            $purchaseOrder = PurchaseOrder::whereKey($purchaseOrder->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($purchaseOrder->status, ['Ordered', 'Partially Received'], true)) {
                throw ValidationException::withMessages([
                    'received' => 'This purchase order is not open for receiving.',
                ]);
            }

            $items = PurchaseOrderItem::where('purchase_order_id', $purchaseOrder->getKey())
                ->lockForUpdate()
                ->get();
            $receivedAny = false;

            foreach ($items as $item) {
                $quantity = (float) ($validated['received'][$item->getKey()] ?? 0);
                $remaining = $item->quantity - $item->received_quantity;

                if ($quantity > $remaining) {
                    throw ValidationException::withMessages([
                        "received.{$item->getKey()}" => "You can receive no more than {$remaining} additional units.",
                    ]);
                }

                if ($quantity < 0.01) {
                    continue;
                }
                $receivedAny = true;

                $product = Product::whereKey($item->prod_id)->lockForUpdate()->firstOrFail();
                $currentStock = $product->inventories()->latest('inv_id')->value('curr_stock') ?? 0;

                Inventory::create([
                    'prod_id' => $product->prod_id,
                    'curr_stock' => $currentStock + $quantity,
                    'move_type' => 'Stock_in',
                    'stock_in' => $quantity,
                    'stock_out' => 0,
                    'move_date' => now(),
                ]);

                $item->increment('received_quantity', $quantity);
            }

            if (! $receivedAny) {
                throw ValidationException::withMessages([
                    'received' => 'Enter at least one quantity received.',
                ]);
            }

            $purchaseOrder->status = $purchaseOrder->items()
                ->whereColumn('received_quantity', '<', 'quantity')
                ->exists()
                    ? 'Partially Received'
                    : 'Received';
            $purchaseOrder->save();

            $receivedQuantities = collect($validated['received'])
                ->filter(fn ($quantity) => (float) $quantity >= 0.01)
                ->map(fn ($quantity) => (float) $quantity)
                ->all();
            AuditLogger::record(
                'delivery.received',
                'Purchase Order',
                $purchaseOrder->purchase_order_id,
                "Received supplier delivery for {$purchaseOrder->po_number}; status is {$purchaseOrder->status}.",
                ['received_quantities' => $receivedQuantities, 'status' => $purchaseOrder->status]
            );
        });

        return redirect()->route('admin.purchase-orders.show', $purchaseOrder)
            ->with('success', 'Received quantities recorded and inventory updated.');
    }
}
