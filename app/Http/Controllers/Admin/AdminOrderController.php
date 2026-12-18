<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Payment;
use App\Models\Inventory;
use App\Support\RoleAccess;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminOrderController extends Controller
{
    /**
     * Display a listing of orders with filtering options.
     */
    public function index(Request $request)
    {
        // Start building the query with essential relationships
        $orders = Order::with(['customer', 'delivery', 'orderDetails.product']);
        $user = $request->user();

        if ($user->role === RoleAccess::CASHIER) {
            $orders->where('created_by', $user->getKey());
        }
        
        // Apply filters if present
        if ($request->has('status') && !empty($request->status)) {
            $orders = $orders->where('order_status', $request->status);
        }
        
        if ($request->has('type') && !empty($request->type)) {
            $orders = $orders->where('order_type', $request->type);
        }
        
        if ($request->has('date_from') && !empty($request->date_from)) {
            $orders = $orders->whereDate('order_date', '>=', $request->date_from);
        }
        
        if ($request->has('date_to') && !empty($request->date_to)) {
            $orders = $orders->whereDate('order_date', '<=', $request->date_to);
        }
        
        // Get basic statistics for the header
        $basicStats = $this->getBasicOrderStats(
            $user->role === RoleAccess::CASHIER ? (int) $user->getKey() : null
        );
        
        // Order by date descending and paginate
        $orders = $orders->orderBy('order_date', 'desc')->paginate(8);
        
        return view('admin.orders.index', array_merge(
            compact('orders'), 
            $basicStats
        ));
    }

    /**
     * Show the form for creating a new order.
     */
    public function create(Request $request)
    {
        $customers = Customer::orderBy('lname')->orderBy('fname')->get();
        $products = Product::where('status', 'Active')
            ->whereNull('archived_at')
            ->with(['pricing' => function ($query) {
                $query->whereNull('end_date')->orWhere('end_date', '>=', now());
            }, 'inventories' => function ($query) {
                $query->latest('inv_id')->limit(1);
            }])
            ->orderBy('name')
            ->get();
        
        $draft = $request->boolean('restore')
            ? $request->session()->pull('sale_draft', [])
            : [];
        $formData = array_replace($draft, $request->session()->get('_old_input', []));
        $selectedCustomerId = $formData['cus_id'] ?? $request->query('customer_id');
        $productRows = $formData['products'] ?? [];
        $productRows = is_array($productRows)
            ? array_map(static fn ($row) => is_array($row) ? $row : [], array_values($productRows))
            : [];

        while (count($productRows) < 5) {
            $productRows[] = ['prod_id' => '', 'quantity' => 0];
        }

        return view('admin.orders.create', compact(
            'customers',
            'products',
            'selectedCustomerId',
            'formData',
            'productRows'
        ));
    }

    /**
     * Store a newly created order in storage.
     */
    public function store(Request $request)
    {
        if ($request->input('_action') === 'edit') {
            $request->session()->put('sale_draft', $request->only([
                'cus_id',
                'pay_method',
                'amount_tendered',
                'reference_number',
                'order_type',
                'products',
                'delivery_date',
                'street',
                'city',
                'province',
                'special_instructions',
                'delivery_cost',
            ]));

            return redirect()->route('admin.orders.create', ['restore' => 1]);
        }

        $validated = $request->validate([
            'cus_id' => 'required|exists:customers,cus_id',
            'pay_method' => 'required|in:Cash,Cash on Delivery,GCash',
            'amount_tendered' => 'nullable|numeric|min:0',
            'reference_number' => 'nullable|string|max:100|required_if:pay_method,GCash',
            'order_type' => 'required|in:Retail,Bulk',
            'products' => 'required|array|min:1',
            'products.*.prod_id' => 'nullable|integer',
            'products.*.quantity' => 'nullable|numeric|min:0',
            'delivery_date' => 'nullable|date',
            'street' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'province' => 'nullable|string|max:255',
            'special_instructions' => 'nullable|string|max:2000',
            'delivery_cost' => 'nullable|numeric|min:0',
        ]);

        $lines = collect($validated['products'])
            ->filter(fn (array $line) => ! empty($line['prod_id']))
            ->values();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['products' => 'Select at least one product.']);
        }

        if ($lines->contains(fn (array $line) => (float) ($line['quantity'] ?? 0) < 0.01)) {
            throw ValidationException::withMessages(['products' => 'Each selected product must have a quantity of at least one.']);
        }

        $productIds = $lines->pluck('prod_id')->map(fn ($id) => (int) $id);
        if ($productIds->unique()->count() !== $productIds->count()) {
            throw ValidationException::withMessages(['products' => 'A product can only be added once.']);
        }

        if ($validated['pay_method'] === 'GCash' && empty($validated['reference_number'])) {
            throw ValidationException::withMessages(['reference_number' => 'Enter the GCash transaction reference.']);
        }

        $order = DB::transaction(function () use ($request, $validated, $lines, $productIds) {
            $products = Product::whereIn('prod_id', $productIds)
                ->orderBy('prod_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('prod_id');

            $saleLines = [];
            $subtotal = 0;

            foreach ($lines as $line) {
                $product = $products->get((int) $line['prod_id']);
                if (! $product || $product->archived_at || $product->status !== 'Active') {
                    throw ValidationException::withMessages([
                        'products' => 'One or more selected products are no longer available for sale.',
                    ]);
                }

                $latestInventory = Inventory::where('prod_id', $product->prod_id)
                    ->orderByDesc('inv_id')
                    ->lockForUpdate()
                    ->first();
                $availableStock = (float) ($latestInventory?->curr_stock ?? 0);
                $quantity = (float) $line['quantity'];

                if ($quantity > $availableStock) {
                    throw ValidationException::withMessages([
                        'products' => "{$product->name} only has {$availableStock} available.",
                    ]);
                }

                $unitPrice = (float) $product->price;
                if ($unitPrice <= 0) {
                    throw ValidationException::withMessages([
                        'products' => "{$product->name} does not have a valid selling price.",
                    ]);
                }
                $lineSubtotal = round($unitPrice * $quantity, 2);
                $saleLines[] = compact('product', 'quantity', 'unitPrice', 'lineSubtotal', 'availableStock');
                $subtotal += $lineSubtotal;
            }

            $deliveryCost = (float) ($validated['delivery_cost'] ?? 0);
            $totalDue = round($subtotal + $deliveryCost, 2);
            $minimumPayment = $validated['order_type'] === 'Bulk'
                ? round($totalDue * 0.30, 2)
                : $totalDue;
            $payMethod = $validated['pay_method'];
            $amountTendered = $payMethod === 'Cash on Delivery'
                ? 0
                : round((float) ($validated['amount_tendered'] ?? 0), 2);

            if ($payMethod !== 'Cash on Delivery' && $amountTendered < $minimumPayment) {
                throw ValidationException::withMessages([
                    'amount_tendered' => 'The payment must be at least ₱'.number_format($minimumPayment, 2).'.',
                ]);
            }

            if ($payMethod === 'GCash' && $amountTendered > $totalDue) {
                throw ValidationException::withMessages([
                    'amount_tendered' => 'GCash payments cannot exceed the order total.',
                ]);
            }

            if (
                $payMethod === 'GCash'
                && Payment::where('reference_number', $validated['reference_number'])->exists()
            ) {
                throw ValidationException::withMessages([
                    'reference_number' => 'This GCash reference number has already been used.',
                ]);
            }

            $amountPaid = min($amountTendered, $totalDue);
            $changeAmount = $payMethod === 'Cash'
                ? round(max(0, $amountTendered - $totalDue), 2)
                : 0;
            $isPaid = $amountPaid >= $totalDue;
            $paymentStatus = $amountPaid > 0 || $isPaid ? 'Paid' : 'Pending';

            $order = Order::create([
                'cus_id' => $validated['cus_id'],
                'created_by' => $request->user()->getKey(),
                'order_date' => now(),
                'total_amount' => round($subtotal, 2),
                'pay_status' => $isPaid ? 'Paid' : 'Unpaid',
                'order_status' => $isPaid ? 'Completed' : ($amountPaid > 0 ? 'Processing' : 'Pending'),
                'order_type' => $validated['order_type'],
            ]);

            Delivery::create([
                'order_id' => $order->order_id,
                'delivery_date' => $validated['delivery_date'] ?? null,
                'street' => $validated['street'] ?? null,
                'city' => $validated['city'] ?? null,
                'province' => $validated['province'] ?? null,
                'special_instructions' => $validated['special_instructions'] ?? null,
                'delivery_status' => 'Pending',
                'delivery_cost' => $deliveryCost,
            ]);

            foreach ($saleLines as $saleLine) {
                OrderDetail::create([
                    'order_id' => $order->order_id,
                    'prod_id' => $saleLine['product']->prod_id,
                    'quantity' => $saleLine['quantity'],
                    'unit_price' => $saleLine['unitPrice'],
                    'subtotal' => $saleLine['lineSubtotal'],
                ]);

                Inventory::create([
                    'prod_id' => $saleLine['product']->prod_id,
                    'curr_stock' => $saleLine['availableStock'] - $saleLine['quantity'],
                    'move_type' => 'Stock_out',
                    'stock_out' => $saleLine['quantity'],
                    'stock_in' => 0,
                    'move_date' => now(),
                ]);
            }

            Payment::create([
                'cus_id' => $validated['cus_id'],
                'order_id' => $order->order_id,
                'amount_paid' => $amountPaid,
                'change_amount' => $changeAmount,
                'outstanding_balance' => round($totalDue - $amountPaid, 2),
                'pay_date' => now(),
                'pay_method' => $payMethod,
                'reference_number' => $payMethod === 'GCash' ? $validated['reference_number'] : null,
                'invoice_number' => 'INV-'.$order->order_id.'-'.Str::upper(Str::random(6)),
                'pay_status' => $paymentStatus,
            ]);

            AuditLogger::record(
                'sale.created',
                'Order',
                $order->order_id,
                "Sale #{$order->order_id} created for ₱".number_format($totalDue, 2).'.',
                [
                    'amount' => $totalDue,
                    'item_count' => count($saleLines),
                    'order_status' => $order->order_status,
                ]
            );

            return $order;
        });

        $request->session()->forget('sale_draft');

        return redirect()->route('admin.orders.show', $order->order_id)
            ->with('success', 'Sale completed successfully.');
    }

    /**
     * Display the specified order with all related information.
     */
    public function show(Order $order)
{
    if (! request()->user()->canAccessOrder($order)) {
        return redirect()->route('admin.dashboard')
            ->with('error', 'You are not authorized to view that order.');
    }

        $order->load([
            'customer',
            'orderDetails.product',
            'delivery',
            'payments',
        ]);

        $orderSummary = $this->buildOrderSummary($order);

        return view('admin.orders.show', compact('order', 'orderSummary'));
    }

    public function receipt(Order $order)
    {
        if (! request()->user()->canAccessOrder($order)) {
            return redirect()->route('admin.dashboard')
                ->with('error', 'You are not authorized to view that receipt.');
        }

        $order->load([
            'customer',
            'orderDetails.product',
            'delivery',
            'payments',
        ]);

        $orderSummary = $this->buildOrderSummary($order);

        return view('admin.orders.receipt', compact('order', 'orderSummary'));
    }

    private function buildOrderSummary(Order $order): array
    {
        $subtotal = $order->orderDetails->sum('subtotal');
        $deliveryCost = (float) ($order->delivery?->delivery_cost ?? 0);

        return [
            'subtotal' => $subtotal,
            'delivery_cost' => $deliveryCost,
            'total_paid' => $order->payments->sum('amount_paid'),
            'total_due' => $subtotal + $deliveryCost,
        ];
    }

    /**
     * Show the form for editing the specified order.
     */
    public function edit(Order $order)
    {
        $order->load([
            'customer',
            'orderDetails.product',
            'delivery',
            'payments'
        ]);
        
        $customers = Customer::all();
        $products = Product::where('status', 'Active')->whereNull('archived_at')->get();
        $orderDetails = $order->orderDetails;
        $delivery = $order->delivery;
        
        return view('admin.orders.edit', compact('order', 'customers', 'products', 'orderDetails', 'delivery'));
    }

    /**
     * Update the specified order in storage.
     */
    public function update(Request $request, Order $order)
    {
        $validated = $request->validate([
            'order_status' => 'required|in:Pending,Processing,Completed,Cancelled',
            'order_type' => 'required|in:Retail,Bulk',
            'products' => 'nullable|array',
            'products.*.prod_id' => 'nullable|exists:products,prod_id',
            'products.*.quantity' => 'nullable|numeric|min:0',
            'delivery_date' => 'nullable|date',
            'street' => 'nullable|string',
            'city' => 'nullable|string',
            'province' => 'nullable|string',
            'special_instructions' => 'nullable|string',
            'delivery_cost' => 'nullable|numeric|min:0',
        ]);
        
        DB::beginTransaction();
        
        try {
            // Update basic order information
            $order->update([
                'order_status' => $validated['order_status'],
                'order_type' => $validated['order_type']
            ]);
            
            // Update delivery information if provided
            if ($request->has('delivery_date') || $request->has('street')) {
                $order->delivery->update([
                    'delivery_date' => $request->delivery_date,
                    'street' => $request->street,
                    'city' => $request->city,
                    'province' => $request->province,
                    'special_instructions' => $request->special_instructions,
                    'delivery_cost' => $request->delivery_cost ?? 0
                ]);
            }
            
            // Handle product updates if products were submitted
            if ($request->has('products')) {
                $totalAmount = 0;
                $currentDetails = $order->orderDetails->keyBy('prod_id');
                $updatedProductIds = [];
                
                foreach ($request->products as $productData) {
                    // Skip empty product selections
                    if (empty($productData['prod_id'])) {
                        continue;
                    }
                    
                    $productId = $productData['prod_id'];
                    $quantity = (float) ($productData['quantity'] ?? 0);
                    $updatedProductIds[] = $productId;
                    
                    // Skip if quantity is zero
                    if ($quantity <= 0) {
                        continue;
                    }
                    
                    $product = Product::findOrFail($productId);
                    if (! $currentDetails->has($productId) && ($product->archived_at || $product->status !== 'Active')) {
                        throw ValidationException::withMessages([
                            'products' => "{$product->name} is no longer available for new sales.",
                        ]);
                    }
                    $subtotal = $product->price * $quantity;
                    
                    // Check if this product is already in the order
                    if ($currentDetails->has($productId)) {
                        $detail = $currentDetails->get($productId);
                        $oldQuantity = $detail->quantity;
                        
                        // Update existing order detail if quantity changed
                        if ($quantity != $oldQuantity) {
                            // Update inventory - adjust the difference
                            $quantityDiff = $quantity - $oldQuantity;
                            
                            if ($quantityDiff > 0) {
                                // Adding more of the product - check if enough stock
                                if ($product->getStockAttribute() < $quantityDiff) {
                                    throw new \Exception("Insufficient stock for {$product->name}. Only {$product->getStockAttribute()} additional units available.");
                                }
                                
                                // Record stock out for additional quantity
                                Inventory::create([
                                    'prod_id' => $productId,
                                    'curr_stock' => $product->getStockAttribute() - $quantityDiff,
                                    'move_type' => 'Stock_out',
                                    'stock_out' => $quantityDiff,
                                    'stock_in' => 0,
                                    'move_date' => now(),
                                ]);
                            } elseif ($quantityDiff < 0) {
                                // Returning some of the product
                                Inventory::create([
                                    'prod_id' => $productId,
                                    'curr_stock' => $product->getStockAttribute() + abs($quantityDiff),
                                    'move_type' => 'Stock_in',
                                    'stock_in' => abs($quantityDiff),
                                    'stock_out' => 0,
                                    'move_date' => now(),
                                ]);
                            }
                            
                            // Update the order detail
                            $detail->update([
                                'quantity' => $quantity,
                                'unit_price' => $product->price,
                                'subtotal' => $subtotal
                            ]);
                        }
                    } else {
                        // This is a new product being added to the order
                        // Check if enough stock
                        if ($product->getStockAttribute() < $quantity) {
                            throw new \Exception("Insufficient stock for {$product->name}. Only {$product->getStockAttribute()} available.");
                        }
                        
                        // Create new order detail
                        OrderDetail::create([
                            'order_id' => $order->order_id,
                            'prod_id' => $productId,
                            'quantity' => $quantity,
                            'unit_price' => $product->price,
                            'subtotal' => $subtotal
                        ]);
                        
                        // Record stock out
                        Inventory::create([
                            'prod_id' => $productId,
                            'curr_stock' => $product->getStockAttribute() - $quantity,
                            'move_type' => 'Stock_out',
                            'stock_out' => $quantity,
                            'stock_in' => 0,
                            'move_date' => now(),
                        ]);
                    }
                    
                    // Add to total amount
                    $totalAmount += $subtotal;
                }
                
                // Handle products that were removed from the order
                foreach ($currentDetails as $prodId => $detail) {
                    if (!in_array($prodId, $updatedProductIds)) {
                        // Return the quantity to inventory
                        $returnQuantity = $detail->quantity;
                        
                        Inventory::create([
                            'prod_id' => $prodId,
                            'curr_stock' => $detail->product->getStockAttribute() + $returnQuantity,
                            'move_type' => 'Stock_in',
                            'stock_in' => $returnQuantity,
                            'stock_out' => 0,
                            'move_date' => now(),
                        ]);
                        
                        // Delete the order detail
                        $detail->delete();
                    }
                }
                
                $totalDue = $totalAmount + ($order->delivery->delivery_cost ?? 0);

                $order->update(['total_amount' => $totalAmount]);
                
                // Update payment outstanding balance if there's an initial payment record
                $initialPayment = $order->payments->where('amount_paid', 0)->first();
                if ($initialPayment) {
                    $initialPayment->update([
                        'outstanding_balance' => $totalDue
                    ]);
                }
                
                // Check if payment status needs to be updated based on total
                $totalPaid = $order->payments->where('pay_status', 'Paid')->sum('amount_paid');
                if ($totalPaid >= $totalDue && $totalDue > 0) {
                    $order->update(['order_status' => 'Completed']);
                } elseif ($totalPaid > 0 && $totalPaid < $totalDue) {
                    $order->update(['order_status' => 'Processing']);
                }
            }
            
            DB::commit();
            
            return redirect()->route('admin.orders.show', $order)
                ->with('success', 'Order updated successfully');
                
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Failed to update order: ' . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Remove the specified order from storage.
     */
    public function destroy(Order $order)
    {
        // Check if the order can be deleted (e.g., not delivered)
        if ($order->delivery && $order->delivery->delivery_status === 'Delivered') {
            return redirect()->back()
                ->with('error', 'Cannot delete an order that has already been delivered.');
        }
        
        DB::beginTransaction();
        
        try {
            // If needed, restore product inventory before deletion
            foreach ($order->orderDetails as $detail) {
                if ($detail->product) {
                    // Create inventory movement record for the returned stock
                    Inventory::create([
                        'prod_id' => $detail->prod_id,
                        'curr_stock' => $detail->product->getStockAttribute() + $detail->quantity,
                        'move_type' => 'Stock_in',
                        'stock_in' => $detail->quantity,
                        'stock_out' => 0,
                        'move_date' => now(),
                    ]);
                }
            }
            
            // Delete order (cascade will handle details, delivery, payments)
            $order->delete();
            
            DB::commit();
            
            return redirect()->route('admin.orders.index')
                ->with('success', 'Order deleted successfully');
                
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Failed to delete order: ' . $e->getMessage());
        }
    }
    
    /**
     * Update order status (AJAX).
     */
    public function updateStatus(Request $request, Order $order)
    {
        if (! $request->user()->canAccessOrder($order)) {
            return redirect()->route('admin.dashboard')
                ->with('error', 'You are not authorized to update that order.');
        }

        $validated = $request->validate([
            'status' => 'required|in:Pending,Processing,Completed,Cancelled',
        ]);
        
        $previousStatus = $order->order_status;
        $order->update(['order_status' => $validated['status']]);

        if ($previousStatus !== $order->order_status) {
            AuditLogger::record(
                'order.status_changed',
                'Order',
                $order->order_id,
                "Order #{$order->order_id} status changed from {$previousStatus} to {$order->order_status}.",
                ['from' => $previousStatus, 'to' => $order->order_status]
            );
        }
        
        return response()->json([
            'success' => true,
            'message' => 'Order status updated successfully'
        ]);
    }
    
    /**
     * Add payment to an order.
     */
    public function addPayment(Request $request, Order $order)
    {
        if (! $request->user()->canAccessOrder($order)) {
            return redirect()->route('admin.dashboard')
                ->with('error', 'You are not authorized to update that order.');
        }

        $validated = $request->validate([
            'amount_paid' => 'required|numeric|min:0.01',
            'pay_method' => 'required|in:Cash,Cash on Delivery,GCash',
            'reference_number' => 'nullable|string|max:100|required_if:pay_method,GCash',
        ]);

        DB::transaction(function () use ($validated, $order): void {
            $lockedOrder = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $lockedOrder->load('delivery');
            $totalDue = (float) $lockedOrder->total_amount + (float) ($lockedOrder->delivery?->delivery_cost ?? 0);
            $totalPaid = $lockedOrder->payments()->where('pay_status', 'Paid')->sum('amount_paid');
            $remainingBalance = max(0, $totalDue - $totalPaid);
            $newPaymentAmount = (float) $validated['amount_paid'];

            if ($newPaymentAmount > $remainingBalance) {
                throw ValidationException::withMessages([
                    'amount_paid' => 'Payment amount exceeds the remaining balance of ₱'.number_format($remainingBalance, 2).'.',
                ]);
            }

            if (
                $validated['pay_method'] === 'GCash'
                && Payment::where('reference_number', $validated['reference_number'])->exists()
            ) {
                throw ValidationException::withMessages([
                    'reference_number' => 'This GCash reference number has already been used.',
                ]);
            }

            $payment = Payment::create([
                'cus_id' => $lockedOrder->cus_id,
                'order_id' => $lockedOrder->order_id,
                'amount_paid' => $newPaymentAmount,
                'change_amount' => 0,
                'outstanding_balance' => max(0, $remainingBalance - $newPaymentAmount),
                'pay_date' => now(),
                'pay_method' => $validated['pay_method'],
                'invoice_number' => 'INV-'.$lockedOrder->order_id.'-'.Str::upper(Str::random(6)),
                'pay_status' => 'Paid',
                'reference_number' => $validated['pay_method'] === 'GCash'
                    ? $validated['reference_number']
                    : null,
            ]);

            AuditLogger::record(
                'payment.recorded',
                'Payment',
                $payment->pay_id,
                "Payment of ₱".number_format($newPaymentAmount, 2)." recorded for order #{$lockedOrder->order_id}.",
                [
                    'order_id' => $lockedOrder->order_id,
                    'amount' => $newPaymentAmount,
                    'method' => $validated['pay_method'],
                ]
            );

            $newTotalPaid = $totalPaid + $newPaymentAmount;
            $lockedOrder->update([
                'order_status' => $newTotalPaid >= $totalDue ? 'Completed' : 'Processing',
                'pay_status' => $newTotalPaid >= $totalDue ? 'Paid' : 'Unpaid',
            ]);
        });

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'Payment of ₱'.number_format((float) $validated['amount_paid'], 2).' added successfully.');
    }
    
    /**
     * Export orders report.
     */
    public function export(Request $request)
    {
        // Get filtered orders
        $orders = Order::with(['customer', 'orderDetails'])
            ->when($request->status, function($query, $status) {
                return $query->where('order_status', $status);
            })
            ->when($request->date_from, function($query, $date) {
                return $query->whereDate('order_date', '>=', $date);
            })
            ->when($request->date_to, function($query, $date) {
                return $query->whereDate('order_date', '<=', $date);
            })
            ->get();
            
        // Return an export file or response
        return redirect()->back()
            ->with('success', 'Orders exported successfully. ' . $orders->count() . ' orders included.');
    }
    
    /**
     * Dashboard view for order management with comprehensive analytics.
     */
    public function dashboard(Request $request) 
    {
        // Get basic stats
        $basicStats = $this->getBasicOrderStats();
        
        $totalOrders = $basicStats['total_orders'];
        
        $monthExpression = match (DB::connection()->getDriverName()) {
            'sqlite' => "CAST(strftime('%m', order_date) AS INTEGER)",
            'pgsql' => 'EXTRACT(MONTH FROM order_date)',
            default => 'MONTH(order_date)',
        };

        // Additional analytics that are only needed for the dashboard
        $analytics = [
            // Sales analytics over time
            'monthly_sales' => Order::where('order_status', 'Paid')
                ->selectRaw("{$monthExpression} as month, SUM(total_amount) as total")
                ->whereYear('order_date', date('Y'))
                ->groupBy('month')
                ->orderBy('month')
                ->get()
                ->pluck('total', 'month')
                ->toArray(),
                
            // Product performance
            'top_products' => DB::table('order_details')
                ->join('products', 'order_details.prod_id', '=', 'products.prod_id')
                ->selectRaw('products.name, SUM(order_details.quantity) as total_quantity')
                ->groupBy('products.prod_id', 'products.name')
                ->orderByDesc('total_quantity')
                ->limit(5)
                ->get(),
                
            // Customer insights
            'top_customers' => DB::table('orders')
                ->join('customers', 'orders.cus_id', '=', 'customers.cus_id')
                ->selectRaw('customers.fname, customers.lname, COUNT(orders.order_id) as order_count, SUM(orders.total_amount) as total_spent')
                ->groupBy('customers.cus_id', 'customers.fname', 'customers.lname')
                ->orderByDesc('total_spent')
                ->limit(5)
                ->get(),
                
            // Delivery statistics
            'delivery_stats' => [
                'pending_deliveries' => Delivery::where('delivery_status', 'Pending')->count(),
                'out_for_delivery' => Delivery::where('delivery_status', 'Out for Delivery')->count(),
                'delivered' => Delivery::where('delivery_status', 'Delivered')->count(),
            ]
        ];
        
        $orderData = [
            'pay_method' => $request->pay_method,
            'order_type' => $request->order_type,
            'delivery_date' => $request->delivery_date,
            'street' => $request->street,
            'city' => $request->city,
            'province' => $request->province,
            'special_instructions' => $request->special_instructions,
            'delivery_cost' => $request->delivery_cost ?: 0,
            'products' => [],
            'subtotal' => 0
        ];
        
        $subtotal = 0;
        $customer = null;
        
        // Get customer if ID is provided
        if ($request->has('cus_id')) {
            $customer = Customer::find($request->cus_id);
        }
        
        // Process products
        if ($request->has('products')) {
            foreach ($request->products as $index => $productData) {
                if (!empty($productData['prod_id'])) {
                    $product = Product::where('status', 'Active')
                        ->whereNull('archived_at')
                        ->findOrFail($productData['prod_id']);
                    $quantity = (float) $productData['quantity'];
                    
                    if ($quantity <= 0) continue;
                    
                    // Check stock availability
                    if ($quantity > $product->getStockAttribute()) {
                        return back()->with('error', 'Not enough stock for ' . $product->name . '. Available: ' . $product->getStockAttribute());
                    }
                    
                    $productSubtotal = $product->price * $quantity;
                    $subtotal += $productSubtotal;
                    
                    $orderData['products'][] = [
                        'prod_id' => $product->prod_id,
                        'name' => $product->name,
                        'category' => $product->category,
                        'price' => $product->price,
                        'unit' => $product->unit,
                        'quantity' => $quantity,
                        'subtotal' => $productSubtotal,
                    ];
                }
            }
        }
        
        // Calculate total amount
        $orderData['subtotal'] = $subtotal;
        $orderData['total_amount'] = $subtotal + $orderData['delivery_cost'];
        
        return view('admin.orders.calculate', compact('orderData', 'customer', 'analytics', 'basicStats', 'totalOrders'));
    }

    /**
     * Calculate order details before final placement.
     */
    public function calculate(Request $request)
    {
        $validated = $request->validate([
            'cus_id' => 'required|exists:customers,cus_id',
            'pay_method' => 'required|in:Cash,Cash on Delivery,GCash',
            'amount_tendered' => 'nullable|numeric|min:0',
            'reference_number' => 'nullable|string|max:100',
            'order_type' => 'required|in:Retail,Bulk',
            'products' => 'required|array|min:1',
            'products.*.prod_id' => 'nullable|integer',
            'products.*.quantity' => 'nullable|numeric|min:0',
            'delivery_date' => 'nullable|date',
            'street' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'province' => 'nullable|string|max:255',
            'special_instructions' => 'nullable|string|max:2000',
            'delivery_cost' => 'nullable|numeric|min:0',
        ]);

        $lines = collect($validated['products'])
            ->filter(fn (array $line) => ! empty($line['prod_id']))
            ->values();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['products' => 'Select at least one product.']);
        }

        if ($lines->contains(fn (array $line) => (float) ($line['quantity'] ?? 0) < 0.01)) {
            throw ValidationException::withMessages(['products' => 'Each selected product must have a quantity of at least one.']);
        }

        $productIds = $lines->pluck('prod_id')->map(fn ($id) => (int) $id);
        if ($productIds->unique()->count() !== $productIds->count()) {
            throw ValidationException::withMessages(['products' => 'A product can only be added once.']);
        }

        $orderData = [
            'cus_id' => $validated['cus_id'],
            'pay_method' => $validated['pay_method'],
            'amount_tendered' => $validated['amount_tendered'] ?? null,
            'reference_number' => $validated['reference_number'] ?? null,
            'order_type' => $validated['order_type'],
            'delivery_date' => $validated['delivery_date'] ?? null,
            'street' => $validated['street'] ?? null,
            'city' => $validated['city'] ?? null,
            'province' => $validated['province'] ?? null,
            'special_instructions' => $validated['special_instructions'] ?? null,
            'delivery_cost' => (float) ($validated['delivery_cost'] ?? 0),
            'products' => [],
            'subtotal' => 0,
        ];

        $subtotal = 0;
        $customer = Customer::findOrFail($validated['cus_id']);

        foreach ($lines as $line) {
            $product = Product::whereNull('archived_at')
                ->where('status', 'Active')
                ->find($line['prod_id']);

            if (! $product) {
                throw ValidationException::withMessages([
                    'products' => 'One or more selected products are no longer available for sale.',
                ]);
            }

            $quantity = (float) $line['quantity'];
            $availableStock = (float) ($product->inventories()->latest('inv_id')->value('curr_stock') ?? 0);
            if ($quantity > $availableStock) {
                throw ValidationException::withMessages([
                    'products' => "{$product->name} only has {$availableStock} available.",
                ]);
            }

            $unitPrice = (float) $product->price;
            if ($unitPrice <= 0) {
                throw ValidationException::withMessages([
                    'products' => "{$product->name} does not have a valid selling price.",
                ]);
            }
            $productSubtotal = round($unitPrice * $quantity, 2);
            $subtotal += $productSubtotal;

            $orderData['products'][] = [
                'prod_id' => $product->prod_id,
                'sku' => $product->sku,
                'name' => $product->name,
                'category' => $product->category,
                'price' => $unitPrice,
                'unit' => $product->unit,
                'quantity' => $quantity,
                'stock' => $availableStock,
                'subtotal' => $productSubtotal,
            ];
        }

        $orderData['subtotal'] = $subtotal;
        $orderData['total_amount'] = round($subtotal + $orderData['delivery_cost'], 2);
        $orderData['minimum_payment'] = $validated['order_type'] === 'Bulk'
            ? round($orderData['total_amount'] * 0.30, 2)
            : $orderData['total_amount'];

        return view('admin.orders.calculate', compact('orderData', 'customer'));
    }

    /**
     * Get basic order statistics for dashboards and reports.
     *
     * @return array
     */
    private function getBasicOrderStats(?int $createdBy = null)
    {
        $orders = fn () => Order::query()->when(
            $createdBy !== null,
            fn ($query) => $query->where('created_by', $createdBy)
        );

        return [
            'total_orders' => $orders()->count(),
            'pending_orders' => $orders()->where('order_status', 'Pending')->count(),
            'processing_orders' => $orders()->where('order_status', 'Processing')->count(),
            'completed_orders' => $orders()->where('order_status', 'Completed')->count(),
            'cancelled_orders' => $orders()->where('order_status', 'Cancelled')->count(),
            'total_revenue' => $orders()->where('order_status', 'Completed')->sum('total_amount'),
            'pending_revenue' => $orders()->whereIn('order_status', ['Pending', 'Processing'])->sum('total_amount'),
        ];
    }
}
