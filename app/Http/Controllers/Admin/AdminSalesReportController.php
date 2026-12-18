<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SalesReport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminSalesReportController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'period' => 'sometimes|in:daily,weekly,monthly,quarterly,yearly',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);
        $period = $validated['period'] ?? 'daily';
        $startDate = isset($validated['date_from'])
            ? Carbon::parse($validated['date_from'])->startOfDay()
            : $this->defaultStartDateForPeriod($period);
        $endDate = isset($validated['date_to'])
            ? Carbon::parse($validated['date_to'])->endOfDay()
            : Carbon::now()->endOfDay();

        $data = $this->buildReportData($startDate, $endDate, $period);

        return view('admin.sales_reports.index', $data + compact('startDate', 'endDate', 'period'));
    }

    public function export(Request $request)
    {
        // Simple CSV export instead of using Excel package
        $startDate = $request->input('date_from')
            ? Carbon::parse($request->input('date_from'))
            : Carbon::now()->subDays(30);

        $endDate = $request->input('date_to')
            ? Carbon::parse($request->input('date_to'))->endOfDay()
            : Carbon::now()->endOfDay();

        // Get orders data - only include completed orders with paid payments
        $orders = Order::join('payments', 'orders.order_id', '=', 'payments.order_id')
            ->join('customers', 'orders.cus_id', '=', 'customers.cus_id')
            ->select(
                'orders.order_id',
                'orders.created_at',
                'orders.total_amount',
                'orders.order_status',
                'customers.fname',
                'customers.lname',
                'payments.pay_method',
                'payments.pay_status',
                'payments.amount_paid'
            )
            ->whereBetween('orders.created_at', [$startDate, $endDate])
            ->where('orders.order_status', 'Completed') // Only include completed orders
            ->where('payments.pay_status', 'Paid') // Only include paid payments
            ->orderBy('orders.created_at', 'desc')
            ->get();

        // CSV export logic
        $headers = [
            'Order ID', 'Date', 'Customer', 'Total Amount',
            'Payment Method', 'Payment Status', 'Amount Paid', 'Order Status',
        ];

        $callback = function () use ($orders, $headers) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $headers);

            foreach ($orders as $order) {
                fputcsv($file, [
                    $order->order_id,
                    Carbon::parse($order->created_at)->format('M d, Y h:i A'),
                    $order->fname.' '.$order->lname,
                    number_format($order->total_amount, 2),
                    $order->pay_method,
                    $order->pay_status,
                    number_format($order->amount_paid, 2),
                    $order->order_status,
                ]);
            }

            fclose($file);
        };

        $filename = 'sales_report_'.$startDate->format('Y-m-d').'_to_'.$endDate->format('Y-m-d').'.csv';

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function create()
    {
        // Show form to create a new saved report
        return view('admin.sales_reports.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'report_category' => 'required|in:sales,inventory',
            'report_type' => 'required|in:daily,weekly,monthly,quarterly,yearly',
            'sample_data' => 'sometimes|boolean',
            'description' => 'nullable|string',
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
        ]);

        $startDate = Carbon::parse($validated['date_from'])->startOfDay();
        $endDate = Carbon::parse($validated['date_to'])->endOfDay();
        $useSampleData = (bool) ($validated['sample_data'] ?? false);
        $reportData = $useSampleData
            ? $this->buildSampleReportData($startDate, $endDate, $validated['report_type'])
            : $this->buildReportData($startDate, $endDate, $validated['report_type']);
        $category = $validated['report_category'];

        $report = DB::transaction(function () use ($validated, $startDate, $endDate, $reportData, $category, $useSampleData) {
            $name = $this->nextReportName($category, $startDate, $endDate);

            return SalesReport::create([
                'name' => $name,
                'description' => $validated['description']
                    ?? ($useSampleData ? 'Sample data for demonstration only.' : null),
                'report_type' => $validated['report_type'],
                'report_category' => $category,
                'date_from' => $startDate->toDateString(),
                'date_to' => $endDate->toDateString(),
                'total_sales' => $reportData['totalSales'],
                'total_expenses' => $reportData['totalExpenses'],
                'net_profit' => $reportData['netProfit'],
                'date_generated' => now(),
                'generated_by' => Auth::user()?->employee?->emp_id,
                'parameters' => [
                    'period' => $validated['report_type'],
                    'reportCategory' => $category,
                    'dataSource' => $useSampleData ? 'sample' : 'transactions',
                    'dateRange' => [$startDate->toDateString(), $endDate->toDateString()],
                    'salesTrend' => $reportData['salesTrend'],
                    'topProducts' => $reportData['topProducts']->toArray(),
                    'salesByCategory' => $reportData['salesByCategory']->toArray(),
                    'paymentMethods' => $reportData['paymentMethods']->toArray(),
                    'inventorySummary' => $reportData['inventorySummary'],
                    'inventoryItems' => $reportData['inventoryItems']->toArray(),
                ],
            ]);
        });

        return redirect()->route('admin.sales_reports.show', $report->report_id)
            ->with('success', 'Report generated and saved successfully.');
    }

    /**
     * Calculate expenses for a given date range
     */
    private function calculateExpenses($startDate, $endDate)
    {
        // First try to calculate based on original product costs
        $productCosts = DB::table('order_details')
            ->join('products', 'order_details.prod_id', '=', 'products.prod_id')
            ->join('orders', 'order_details.order_id', '=', 'orders.order_id')
            ->join('pricing', function ($join) {
                $join->on('products.prod_id', '=', 'pricing.prod_id')
                    ->whereNull('pricing.end_date');
            })
            ->select(DB::raw('SUM(order_details.quantity * pricing.original_price) as cost'))
            ->whereBetween('orders.created_at', [$startDate, $endDate])
            ->where('orders.order_status', 'Completed')
            ->first();

        // If we have product costs, add operational expenses estimate
        if ($productCosts && $productCosts->cost > 0) {
            // Add 15% operational costs (staff, utilities, etc.)
            return $productCosts->cost * 1.15;
        }

        // Fallback to a simple estimate based on total sales
        // Use our current cost structure estimate
        $totalSales = Order::whereBetween('created_at', [$startDate, $endDate])
            ->where('order_status', 'Completed')
            ->sum('total_amount');

        return $totalSales * 0.65; // Estimate: 65% of sales goes to expenses
    }

    // Update the show method to use report_id primary key
    public function show($id)
    {
        $report = SalesReport::findOrFail($id);
        $startDate = $report->date_from
            ? Carbon::parse($report->date_from)->startOfDay()
            : Carbon::parse($report->date_generated)->startOfMonth();
        $endDate = $report->date_to
            ? Carbon::parse($report->date_to)->endOfDay()
            : Carbon::parse($report->date_generated)->endOfMonth();
        $data = $report->parameters ?? [];

        if (! isset($data['salesTrend'])) {
            $data = $this->buildReportData($startDate, $endDate, $report->report_type);
        }

        return view('admin.sales_reports.show', compact('report', 'data', 'startDate', 'endDate'));
    }

    public function edit($id)
    {
        // Find the saved report
        $report = SalesReport::findOrFail($id);

        return view('admin.sales_reports.edit', compact('report'));
    }

    /**
     * Update the specified sales report.
     */
    public function update(Request $request, $id)
    {
        $report = SalesReport::findOrFail($id);
        $validated = $request->validate([
            'description' => 'nullable|string',
        ]);

        $report->update(['description' => $validated['description'] ?? null]);

        return redirect()->route('admin.sales_reports.show', $report->report_id)
            ->with('success', 'Report description updated successfully.');
    }

    /**
     * Remove the specified sales report.
     */
    public function destroy($report_id)
    {
        // Find and delete the report
        $report = SalesReport::findOrFail($report_id);
        $report->delete();

        return redirect()->route('admin.sales_reports.index')
            ->with('success', 'Sales report deleted successfully.');
    }

    public function savedReports()
    {
        $reports = SalesReport::with(['employee'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return view('admin.sales_reports.saved_reports', compact('reports'));
    }

    private function buildSampleReportData(Carbon $startDate, Carbon $endDate, string $period): array
    {
        $salesValues = [];
        $salesLabels = [];
        $cursor = $this->periodStart($startDate, $period);
        $lastPeriod = $this->periodStart($endDate, $period);
        $index = 0;

        while ($cursor->lte($lastPeriod)) {
            $salesLabels[] = match ($period) {
                'daily' => $cursor->format('M d, Y'),
                'weekly' => 'Week of '.$cursor->format('M d, Y'),
                'monthly' => $cursor->format('M Y'),
                'quarterly' => 'Q'.$cursor->quarter.' '.$cursor->year,
                'yearly' => $cursor->format('Y'),
            };
            $salesValues[] = 9500 + (($index * 2750) % 15500) + ($index % 4 === 3 ? 6200 : 0);
            $cursor = $this->nextPeriod($cursor, $period);
            $index++;
        }

        $totalSales = (float) array_sum($salesValues);
        $transactionCount = max(1, count($salesValues) * 9);
        $averageOrderValue = $totalSales / $transactionCount;
        $topProducts = collect([
            ['name' => 'Washed Sand', 'category' => 'Sand', 'unit' => 'cubic meter', 'units_sold' => 46.5, 'revenue' => $totalSales * 0.28, 'remaining_stock' => 18.5],
            ['name' => 'Crushed Gravel', 'category' => 'Gravel', 'unit' => 'cubic meter', 'units_sold' => 38, 'revenue' => $totalSales * 0.24, 'remaining_stock' => 12],
            ['name' => 'Base Course', 'category' => 'Aggregates', 'unit' => 'cubic meter', 'units_sold' => 31.5, 'revenue' => $totalSales * 0.19, 'remaining_stock' => 7.5],
            ['name' => '3/4 Gravel', 'category' => 'Gravel', 'unit' => 'cubic meter', 'units_sold' => 28, 'revenue' => $totalSales * 0.17, 'remaining_stock' => 4],
            ['name' => 'Filling Sand', 'category' => 'Sand', 'unit' => 'cubic meter', 'units_sold' => 22, 'revenue' => $totalSales * 0.12, 'remaining_stock' => 2],
        ])->map(fn (array $product) => (object) $product);
        $salesByCategory = collect([
            (object) ['category' => 'Sand', 'total' => $totalSales * 0.4],
            (object) ['category' => 'Gravel', 'total' => $totalSales * 0.37],
            (object) ['category' => 'Aggregates', 'total' => $totalSales * 0.23],
        ]);
        $paymentMethods = collect([
            (object) ['pay_method' => 'Cash', 'count' => (int) round($transactionCount * 0.55), 'total' => $totalSales * 0.55],
            (object) ['pay_method' => 'GCash', 'count' => (int) round($transactionCount * 0.3), 'total' => $totalSales * 0.3],
            (object) ['pay_method' => 'Cash on Delivery', 'count' => (int) round($transactionCount * 0.15), 'total' => $totalSales * 0.15],
        ]);
        $inventoryItems = collect([
            ['name' => 'Washed Sand', 'category' => 'Sand', 'unit' => 'cubic meter', 'min_stock_level' => 5, 'units_sold' => 46.5, 'remaining_stock' => 18.5],
            ['name' => 'Crushed Gravel', 'category' => 'Gravel', 'unit' => 'cubic meter', 'min_stock_level' => 5, 'units_sold' => 38, 'remaining_stock' => 12],
            ['name' => 'Base Course', 'category' => 'Aggregates', 'unit' => 'cubic meter', 'min_stock_level' => 10, 'units_sold' => 31.5, 'remaining_stock' => 7.5],
            ['name' => '3/4 Gravel', 'category' => 'Gravel', 'unit' => 'cubic meter', 'min_stock_level' => 5, 'units_sold' => 28, 'remaining_stock' => 4],
            ['name' => 'Filling Sand', 'category' => 'Sand', 'unit' => 'cubic meter', 'min_stock_level' => 5, 'units_sold' => 22, 'remaining_stock' => 2],
        ])->map(fn (array $item) => (object) $item);
        $totalExpenses = $totalSales * 0.65;

        return [
            'totalSales' => $totalSales,
            'totalExpenses' => $totalExpenses,
            'netProfit' => $totalSales - $totalExpenses,
            'transactionCount' => $transactionCount,
            'averageOrderValue' => $averageOrderValue,
            'totalUnitsSold' => 166,
            'salesTrend' => ['labels' => $salesLabels, 'values' => $salesValues],
            'topProducts' => $topProducts,
            'inventoryItems' => $inventoryItems,
            'salesByCategory' => $salesByCategory,
            'paymentMethods' => $paymentMethods,
            'inventorySummary' => [
                'activeProducts' => 24,
                'productsInStock' => 21,
                'lowStockProducts' => 3,
            ],
        ];
    }

    private function buildReportData(Carbon $startDate, Carbon $endDate, string $period): array
    {
        $completedOrders = Order::whereBetween('created_at', [$startDate, $endDate])
            ->where('order_status', 'Completed');
        $totalSales = (float) (clone $completedOrders)->sum('total_amount');
        $transactionCount = (int) (clone $completedOrders)->count();

        $dailyTotals = Order::select(
            DB::raw('DATE(created_at) as sales_date'),
            DB::raw('SUM(total_amount) as total')
        )
            ->whereBetween('created_at', [$startDate, $endDate])
            ->where('order_status', 'Completed')
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('sales_date')
            ->get()
            ->keyBy('sales_date');

        $bucketTotals = [];
        foreach ($dailyTotals as $date => $dailyTotal) {
            $bucket = $this->periodStart(Carbon::parse($date), $period)->toDateString();
            $bucketTotals[$bucket] = ($bucketTotals[$bucket] ?? 0) + (float) $dailyTotal->total;
        }

        $salesTrend = ['labels' => [], 'values' => []];
        $cursor = $this->periodStart($startDate, $period);
        $lastPeriod = $this->periodStart($endDate, $period);

        while ($cursor->lte($lastPeriod)) {
            $periodKey = $cursor->toDateString();

            $salesTrend['labels'][] = match ($period) {
                'daily' => $cursor->format('M d, Y'),
                'weekly' => 'Week of '.$cursor->format('M d, Y'),
                'monthly' => $cursor->format('M Y'),
                'quarterly' => 'Q'.$cursor->quarter.' '.$cursor->year,
                'yearly' => $cursor->format('Y'),
            };
            $salesTrend['values'][] = round($bucketTotals[$periodKey] ?? 0, 2);
            $cursor = $this->nextPeriod($cursor, $period);
        }

        $latestInventory = DB::table('inventories')
            ->select('prod_id', DB::raw('MAX(inv_id) as latest_inv_id'))
            ->groupBy('prod_id');
        $soldItems = DB::table('order_details')
            ->join('orders', 'order_details.order_id', '=', 'orders.order_id')
            ->select('order_details.prod_id', DB::raw('SUM(order_details.quantity) as units_sold'))
            ->whereBetween('orders.created_at', [$startDate, $endDate])
            ->where('orders.order_status', 'Completed')
            ->groupBy('order_details.prod_id');
        $topProducts = DB::table('order_details')
            ->join('orders', 'order_details.order_id', '=', 'orders.order_id')
            ->join('products', 'order_details.prod_id', '=', 'products.prod_id')
            ->leftJoinSub($latestInventory, 'latest_inventory', function ($join) {
                $join->on('products.prod_id', '=', 'latest_inventory.prod_id');
            })
            ->leftJoin('inventories as current_inventory', 'latest_inventory.latest_inv_id', '=', 'current_inventory.inv_id')
            ->select(
                'products.name',
                'products.category',
                'products.unit',
                DB::raw('SUM(order_details.quantity) as units_sold'),
                DB::raw('SUM(order_details.subtotal) as revenue'),
                DB::raw('COALESCE(current_inventory.curr_stock, 0) as remaining_stock')
            )
            ->whereBetween('orders.created_at', [$startDate, $endDate])
            ->where('orders.order_status', 'Completed')
            ->groupBy('products.prod_id', 'products.name', 'products.category', 'products.unit', 'current_inventory.curr_stock')
            ->orderByDesc('units_sold')
            ->limit(10)
            ->get();

        $inventoryItems = DB::table('products')
            ->leftJoinSub($latestInventory, 'latest_inventory', function ($join) {
                $join->on('products.prod_id', '=', 'latest_inventory.prod_id');
            })
            ->leftJoin('inventories as current_inventory', 'latest_inventory.latest_inv_id', '=', 'current_inventory.inv_id')
            ->leftJoinSub($soldItems, 'period_sales', function ($join) {
                $join->on('products.prod_id', '=', 'period_sales.prod_id');
            })
            ->where('products.status', 'Active')
            ->whereNull('products.archived_at')
            ->select(
                'products.name',
                'products.category',
                'products.unit',
                'products.min_stock_level',
                DB::raw('COALESCE(period_sales.units_sold, 0) as units_sold'),
                DB::raw('COALESCE(current_inventory.curr_stock, 0) as remaining_stock')
            )
            ->orderBy('remaining_stock')
            ->orderBy('products.name')
            ->get();

        $salesByCategory = DB::table('order_details')
            ->join('orders', 'order_details.order_id', '=', 'orders.order_id')
            ->join('products', 'order_details.prod_id', '=', 'products.prod_id')
            ->select('products.category', DB::raw('SUM(order_details.subtotal) as total'))
            ->whereBetween('orders.created_at', [$startDate, $endDate])
            ->where('orders.order_status', 'Completed')
            ->groupBy('products.category')
            ->orderByDesc('total')
            ->get();

        $paymentMethods = Payment::select(
            'pay_method',
            DB::raw('COUNT(*) as count'),
            DB::raw('SUM(amount_paid) as total')
        )
            ->whereBetween('pay_date', [$startDate, $endDate])
            ->where('pay_status', 'Paid')
            ->groupBy('pay_method')
            ->orderByDesc('total')
            ->get();

        $inventorySummary = DB::table('products')
            ->leftJoinSub($latestInventory, 'latest_inventory', function ($join) {
                $join->on('products.prod_id', '=', 'latest_inventory.prod_id');
            })
            ->leftJoin('inventories as current_inventory', 'latest_inventory.latest_inv_id', '=', 'current_inventory.inv_id')
            ->where('products.status', 'Active')
            ->whereNull('products.archived_at')
            ->selectRaw('COUNT(*) as active_products')
            ->selectRaw('SUM(CASE WHEN COALESCE(current_inventory.curr_stock, 0) > 0 THEN 1 ELSE 0 END) as products_in_stock')
            ->selectRaw('SUM(CASE WHEN COALESCE(current_inventory.curr_stock, 0) <= products.min_stock_level THEN 1 ELSE 0 END) as low_stock_products')
            ->first();

        $totalExpenses = (float) $this->calculateExpenses($startDate, $endDate);

        return [
            'totalSales' => $totalSales,
            'totalExpenses' => $totalExpenses,
            'netProfit' => $totalSales - $totalExpenses,
            'transactionCount' => $transactionCount,
            'averageOrderValue' => $transactionCount > 0 ? $totalSales / $transactionCount : 0,
            'totalUnitsSold' => (float) DB::table('order_details')
                ->join('orders', 'order_details.order_id', '=', 'orders.order_id')
                ->whereBetween('orders.created_at', [$startDate, $endDate])
                ->where('orders.order_status', 'Completed')
                ->sum('order_details.quantity'),
            'salesTrend' => $salesTrend,
            'topProducts' => $topProducts,
            'inventoryItems' => $inventoryItems,
            'salesByCategory' => $salesByCategory,
            'paymentMethods' => $paymentMethods,
            'inventorySummary' => [
                'activeProducts' => (int) ($inventorySummary->active_products ?? 0),
                'productsInStock' => (int) ($inventorySummary->products_in_stock ?? 0),
                'lowStockProducts' => (int) ($inventorySummary->low_stock_products ?? 0),
            ],
        ];
    }

    private function nextReportName(string $category, Carbon $startDate, Carbon $endDate): string
    {
        $range = [
            'report_category' => $category,
            'date_from' => $startDate->toDateString(),
            'date_to' => $endDate->toDateString(),
        ];
        DB::table('sales_report_sequences')->insertOrIgnore($range + ['last_sequence' => 0]);

        $sequence = DB::table('sales_report_sequences')
            ->where($range)
            ->lockForUpdate()
            ->first();
        $prefix = strtoupper($category).'-'.$startDate->format('Ymd').'-'.$endDate->format('Ymd');
        $nextSequence = (int) $sequence->last_sequence;

        do {
            $nextSequence++;
            $name = $prefix.'-'.str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT);
        } while (SalesReport::where('name', $name)->exists());

        DB::table('sales_report_sequences')
            ->where($range)
            ->update(['last_sequence' => $nextSequence]);

        return $name;
    }

    private function periodStart(Carbon $date, string $period): Carbon
    {
        return match ($period) {
            'weekly' => $date->copy()->startOfWeek(),
            'monthly' => $date->copy()->startOfMonth(),
            'quarterly' => $date->copy()->startOfQuarter(),
            'yearly' => $date->copy()->startOfYear(),
            default => $date->copy()->startOfDay(),
        };
    }

    private function defaultStartDateForPeriod(string $period): Carbon
    {
        $now = Carbon::now();

        return match ($period) {
            'weekly' => $now->copy()->subWeeks(11)->startOfWeek(),
            'monthly' => $now->copy()->subMonths(11)->startOfMonth(),
            'quarterly' => $now->copy()->subQuarters(11)->startOfQuarter(),
            'yearly' => $now->copy()->subYears(4)->startOfYear(),
            default => $now->copy()->subDays(29)->startOfDay(),
        };
    }

    private function nextPeriod(Carbon $date, string $period): Carbon
    {
        return match ($period) {
            'weekly' => $date->copy()->addWeek(),
            'monthly' => $date->copy()->addMonth(),
            'quarterly' => $date->copy()->addQuarter(),
            'yearly' => $date->copy()->addYear(),
            default => $date->copy()->addDay(),
        };
    }
}
