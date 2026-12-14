<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminProductController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\AdminEmployeeController;
use App\Http\Controllers\Admin\AdminCustomerController;
use App\Http\Controllers\Admin\AdminDeliveryController;
use App\Http\Controllers\Admin\AdminInventoryController;
use App\Http\Controllers\Admin\AdminPaymentController;
use App\Http\Controllers\Admin\AdminSalesReportController;
use App\Http\Controllers\Admin\AdminSupplierController;
use App\Http\Controllers\Admin\AdminPurchaseOrderController;
use App\Http\Controllers\Admin\AdminAuditLogController;


// Public Routes
Route::get('/', function () {
    return view('welcome');
});

// Static Pages
Route::get('/about', function () {
    return view('pages.about');
})->name('about');

Route::get('/contact', function () {
    return view('pages.contact');
})->name('contact');

Route::get('/terms', function () {
    return view('auth.terms');
})->name('terms');

Route::get('/privacy', function () {
    return view('auth.privacy');
})->name('privacy');

// Guest Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

// Authenticated Routes
Route::middleware(['auth'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Admin Routes
    Route::middleware(['Admin'])->prefix('admin')->name('admin.')->group(function () {
        // Admin Dashboard
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::post('/dashboard/notifications/{id}/mark-read', [AdminDashboardController::class, 'markNotificationAsRead'])->name('dashboard.notifications.mark-read');
        Route::get('/audit-logs', [AdminAuditLogController::class, 'index'])->name('audit-logs.index');

        // Manage Products
        Route::resource('products', AdminProductController::class);
        Route::post('products/{product}/restore', [AdminProductController::class, 'restore'])->name('products.restore');

        // Manage Orders - IMPORTANT: Define specific routes BEFORE the resource route
        Route::post('orders/calculate', [AdminOrderController::class, 'calculate'])->name('orders.calculate');
        Route::get('orders/dashboard', [AdminOrderController::class, 'dashboard'])->name('orders.dashboard');
        Route::get('orders/export', [AdminOrderController::class, 'export'])->name('orders.export');
        Route::get('orders/{order}/receipt', [AdminOrderController::class, 'receipt'])->name('orders.receipt');
        Route::post('orders/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.update-status');
        Route::post('orders/{order}/payment', [AdminOrderController::class, 'addPayment'])->name('orders.add-payment');
        
        // Now define the resource route WITHOUT conflicting with the above specific routes
        Route::resource('orders', AdminOrderController::class)->except(['store']);
        // Define store separately to avoid conflicts with calculate route
        Route::post('orders', [AdminOrderController::class, 'store'])->name('orders.store');

        // Manage Employees
        
        Route::resource('employees', AdminEmployeeController::class);
        Route::get('staff-monitoring', [AdminEmployeeController::class, 'monitoring'])->name('staff-monitoring');

        // Manage Customers
        Route::get('customers/export', [AdminCustomerController::class, 'export'])->name('customers.export');
        Route::resource('customers', AdminCustomerController::class);

        // Manage Deliveries
        Route::get('/deliveries/export', [AdminDeliveryController::class, 'export'])->name('deliveries.export');
        Route::get('/deliveries/monitoring', [AdminDeliveryController::class, 'monitoring'])->name('deliveries.monitoring');
        Route::put('/deliveries/{delivery}/quick-update', [AdminDeliveryController::class, 'quickUpdate'])->name('deliveries.quick_update');
        Route::resource('deliveries', AdminDeliveryController::class);
        

        // Manage Inventory
        Route::get('inventories/lowStockAlerts', [AdminInventoryController::class, 'lowStockAlerts'])->name('inventories.low_stock_alerts');
        Route::get('inventories/export', [AdminInventoryController::class, 'export'])->name('inventories.export');
        Route::get('inventories/stockHistory', [AdminInventoryController::class, 'stockHistory'])->name('inventories.stock_history');

        Route::resource('inventories', AdminInventoryController::class);
        
        // Manage Payments
        Route::post('payments/create-from-order/{order}', [AdminPaymentController::class, 'createFromOrder'])->name('payments.create_from_order');
        Route::get('payments/reports', [AdminPaymentController::class, 'reports'])->name('payments.reports');
        Route::get('payments/export', [AdminPaymentController::class, 'export'])->name('payments.export');
        Route::post('payments/{payment}/change-status', [AdminPaymentController::class, 'changeStatus'])->name('payments.change-status');
        Route::resource('payments', AdminPaymentController::class);


        // Manage Sales Reports
        Route::get('sales_reports/export', [AdminSalesReportController::class, 'export'])->name('sales_reports.export');
        Route::get('sales_reports/saved', [AdminSalesReportController::class, 'savedReports'])->name('sales_reports.saved');
        Route::resource('sales_reports', AdminSalesReportController::class);

        // Manage Suppliers
        Route::get('suppliers/export', [AdminSupplierController::class, 'export'])->name('suppliers.export');
        
        Route::resource('suppliers', AdminSupplierController::class);

        // Supplier purchase orders and goods receiving
        Route::get('purchase-orders', [AdminPurchaseOrderController::class, 'index'])->name('purchase-orders.index');
        Route::get('purchase-orders/create', [AdminPurchaseOrderController::class, 'create'])->name('purchase-orders.create');
        Route::post('purchase-orders', [AdminPurchaseOrderController::class, 'store'])->name('purchase-orders.store');
        Route::get('purchase-orders/{purchaseOrder}', [AdminPurchaseOrderController::class, 'show'])->name('purchase-orders.show');
        Route::post('purchase-orders/{purchaseOrder}/receive', [AdminPurchaseOrderController::class, 'receive'])->name('purchase-orders.receive');
    });
});

Route::post('/payments/verify-gcash', [PaymentController::class, 'verifyGcashPayment'])
    ->middleware(['auth', 'Admin'])
    ->name('payments.verify-gcash');

