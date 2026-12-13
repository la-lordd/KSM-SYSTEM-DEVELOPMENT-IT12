<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\Product;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Notification;
use App\Models\Employee;
use App\Models\PurchaseOrder;
use App\Models\AuditLog;
use App\Http\Controllers\Controller;
use App\Support\RoleAccess;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AdminDashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        if ($user->role === RoleAccess::CASHIER) {
            $orders = Order::where('created_by', $user->getKey());
            $analytics = $this->salesAnalytics((int) $user->getKey());

            return view('admin.dashboard.cashier', [
                'todayOrders' => $analytics['todayCompletedOrders'],
                'todayRevenue' => $analytics['todayRevenue'],
                'averageSaleToday' => $analytics['averageSaleToday'],
                'monthRevenue' => $analytics['monthRevenue'],
                'salesChartData' => $analytics['salesChartData'],
                'recentOrders' => (clone $orders)
                    ->with('customer')
                    ->latest('order_date')
                    ->limit(5)
                    ->get(),
                'products' => Product::where('status', 'Active')
                    ->whereNull('archived_at')
                    ->orderBy('name')
                    ->limit(8)
                    ->get(),
            ]);
        }

        if ($user->role === RoleAccess::INVENTORY_CLERK) {
            $products = Product::where('status', 'Active')
                ->whereNull('archived_at')
                ->orderBy('name')
                ->get();
            $lowStockProducts = $products->filter(
                fn (Product $product) => $product->getStockAttribute() <= $product->min_stock_level
            );

            return view('admin.dashboard.inventory', [
                'productCount' => $products->count(),
                'lowStockCount' => $lowStockProducts->count(),
                'lowStockProducts' => $lowStockProducts->take(8),
                'openPurchaseOrders' => PurchaseOrder::whereNotIn('status', ['Received', 'Cancelled'])->count(),
                'recentPurchaseOrders' => PurchaseOrder::with('supplier')->latest()->limit(5)->get(),
            ]);
        }

        if ($user->role === RoleAccess::STORE_MANAGER) {
            $activeProducts = Product::where('status', 'Active')
                ->whereNull('archived_at')
                ->get();
            $lowStockProducts = $activeProducts->filter(
                fn (Product $product) => $product->getStockAttribute() <= $product->min_stock_level
            );
            $analytics = $this->salesAnalytics();

            return view('admin.dashboard.manager', [
                'totalOrders' => Order::count(),
                'totalCustomers' => Customer::count(),
                'totalProducts' => Product::whereNull('archived_at')->count(),
                'pendingDeliveries' => Delivery::whereIn('delivery_status', ['Pending', 'Scheduled'])->count(),
                'todayRevenue' => $analytics['todayRevenue'],
                'todayCompletedOrders' => $analytics['todayCompletedOrders'],
                'averageSaleToday' => $analytics['averageSaleToday'],
                'monthRevenue' => $analytics['monthRevenue'],
                'salesChartData' => $analytics['salesChartData'],
                'recentOrders' => Order::with('customer')->latest('order_date')->limit(8)->get(),
                'recentAuditLogs' => AuditLog::latest('created_at')->limit(5)->get(),
                'lowStockCount' => $lowStockProducts->count(),
                'lowStockProducts' => $lowStockProducts->take(5),
            ]);
        }

        // Get basic stats
        $totalOrders = Order::count();
        $totalCustomers = Customer::count();
        $totalProducts = Product::whereNull('archived_at')->count();
        $totalEmployees = Employee::count();
        
        $analytics = $this->salesAnalytics(null, 30);

        $salesByCategory = DB::table('order_details')
            ->join('orders', 'orders.order_id', '=', 'order_details.order_id')
            ->join('products', 'products.prod_id', '=', 'order_details.prod_id')
            ->select('products.category as product_category')
            ->selectRaw('SUM(order_details.subtotal) as category_revenue')
            ->where('orders.order_status', 'Completed')
            ->whereDate('orders.order_date', '>=', Carbon::now()->subDays(30)->toDateString())
            ->groupBy('product_category')
            ->orderBy('category_revenue', 'desc')
            ->get();

        $monthlyOrders = Order::where('order_status', 'Completed')
            ->whereDate('order_date', '>=', Carbon::today()->subMonths(5)->startOfMonth())
            ->get(['order_date', 'total_amount']);
        $monthlyRevenue = collect(range(5, 0))->map(function (int $monthsAgo) use ($monthlyOrders) {
            $month = Carbon::today()->subMonths($monthsAgo)->startOfMonth();
            $total = $monthlyOrders
                ->filter(fn (Order $order) => $order->order_date->format('Y-m') === $month->format('Y-m'))
                ->sum('total_amount');

            return (object) [
                'month' => $month->format('Y-m'),
                'monthly_revenue' => $total,
            ];
        });

        $inventoryAnalytics = Product::where('status', 'Active')
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get()
            ->map(function (Product $product) {
                return (object) [
                    'prod_id' => $product->prod_id,
                    'product_name' => $product->name,
                    'category' => $product->category,
                    'current_stock' => $product->getStockAttribute(),
                    'minimum_stock' => $product->min_stock_level,
                ];
            })
            ->filter(fn ($product) => $product->current_stock <= $product->minimum_stock)
            ->take(5)
            ->values();
            
        // Get recent orders
        $recentOrders = Order::with(['customer'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();
            
        // Get pending deliveries
        $pendingDeliveries = Delivery::where('delivery_status', 'Pending')
            ->orWhere('delivery_status', 'Scheduled')
            ->count();
            
        // Get latest notifications from triggers
        $notifications = Notification::orderBy('created_at', 'desc')
            ->limit(10)
            ->get();
        $recentAuditLogs = AuditLog::latest('created_at')->limit(5)->get();
        
        // Format data for charts
        $chartData = [
            'dates' => $analytics['salesChartData']['labels'],
            'revenues' => $analytics['salesChartData']['revenues'],
            'orders' => $analytics['salesChartData']['orders'],
            'categories' => $salesByCategory->pluck('product_category'),
            'categoryRevenues' => $salesByCategory->pluck('category_revenue'),
            'months' => $monthlyRevenue->pluck('month'),
            'monthlyRevenues' => $monthlyRevenue->pluck('monthly_revenue'),
        ];
        
        // Weekly growth calculation
        $currentWeekRevenue = Order::where('order_date', '>=', Carbon::now()->startOfWeek())
            ->where('order_status', 'Completed')
            ->sum('total_amount');
            
        $lastWeekRevenue = Order::where('order_date', '>=', Carbon::now()->subWeek()->startOfWeek())
            ->where('order_date', '<', Carbon::now()->startOfWeek())
            ->where('order_status', 'Completed')
            ->sum('total_amount');
            
        $weeklyGrowth = $lastWeekRevenue > 0
            ? (($currentWeekRevenue - $lastWeekRevenue) / $lastWeekRevenue) * 100
            : ($currentWeekRevenue > 0 ? 100 : 0);

        // Return data to view
        return view('admin.dashboard.index', [
            'totalOrders' => $totalOrders,
            'totalCustomers' => $totalCustomers,
            'totalProducts' => $totalProducts,
            'totalEmployees' => $totalEmployees,
            'pendingDeliveries' => $pendingDeliveries,
            'todayRevenue' => $analytics['todayRevenue'],
            'averageSaleToday' => $analytics['averageSaleToday'],
            'todayCompletedOrders' => $analytics['todayCompletedOrders'],
            'monthRevenue' => $analytics['monthRevenue'],
            'weeklyGrowth' => $weeklyGrowth,
            'recentOrders' => $recentOrders,
            'lowStockItems' => $inventoryAnalytics,
            'salesByCategory' => $salesByCategory,
            'notifications' => $notifications,
            'recentAuditLogs' => $recentAuditLogs,
            'chartData' => $chartData,
        ]);
    }

    private function salesAnalytics(?int $createdBy = null, int $trendDays = 7): array
    {
        $completedOrders = Order::where('order_status', 'Completed');
        if ($createdBy !== null) {
            $completedOrders->where('created_by', $createdBy);
        }

        $todayOrders = (clone $completedOrders)->whereDate('order_date', Carbon::today());
        $todayRevenue = (float) (clone $todayOrders)->sum('total_amount');
        $todayCompletedOrders = (clone $todayOrders)->count();
        $monthRevenue = (float) (clone $completedOrders)
            ->whereYear('order_date', Carbon::today()->year)
            ->whereMonth('order_date', Carbon::today()->month)
            ->sum('total_amount');

        $dailyRevenue = (clone $completedOrders)
            ->whereDate('order_date', '>=', Carbon::today()->subDays($trendDays - 1)->toDateString())
            ->selectRaw('DATE(order_date) as sale_date, SUM(total_amount) as revenue, COUNT(*) as order_count')
            ->groupByRaw('DATE(order_date)')
            ->get()
            ->keyBy('sale_date');

        $labels = [];
        $revenues = [];
        $orders = [];
        foreach (range($trendDays - 1, 0) as $daysAgo) {
            $date = Carbon::today()->subDays($daysAgo);
            $dateKey = $date->toDateString();
            $labels[] = $date->format('M d');
            $revenues[] = (float) ($dailyRevenue->get($dateKey)?->revenue ?? 0);
            $orders[] = (int) ($dailyRevenue->get($dateKey)?->order_count ?? 0);
        }

        return [
            'todayRevenue' => $todayRevenue,
            'todayCompletedOrders' => $todayCompletedOrders,
            'averageSaleToday' => $todayCompletedOrders > 0 ? $todayRevenue / $todayCompletedOrders : 0,
            'monthRevenue' => $monthRevenue,
            'salesChartData' => compact('labels', 'revenues', 'orders'),
        ];
    }
    
    public function markNotificationAsRead($id)
    {
        $notification = Notification::findOrFail($id);
        if (
            auth()->user()->role === RoleAccess::INVENTORY_CLERK
            && $notification->type !== 'low_stock'
        ) {
            return redirect()->route('admin.dashboard')
                ->with('error', 'You are not authorized to update that notification.');
        }

        $notification->is_read = true;
        $notification->save();
        
        return back()->with('success', 'Notification marked as read');
    }
}
