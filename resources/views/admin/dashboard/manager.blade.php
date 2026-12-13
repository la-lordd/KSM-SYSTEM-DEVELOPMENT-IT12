@extends('layouts.admin')

@section('admin.content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Store Manager Dashboard</h1>
            <p class="text-muted mb-0">Sales and daily operations overview</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.staff-monitoring') }}" class="btn btn-outline-primary">
                <i class="fas fa-user-clock me-1"></i> Staff Activity
            </a>
            <a href="{{ route('admin.sales_reports.index') }}" class="btn btn-primary">
                <i class="fas fa-chart-line me-1"></i> View Reports
            </a>
        </div>
    </div>

    <div class="row">
        @foreach([
            ['Orders', $totalOrders, 'fa-shopping-cart', 'primary'],
            ['Customers', $totalCustomers, 'fa-users', 'info'],
            ['Products', $totalProducts, 'fa-boxes', 'success'],
            ['Low-Stock Products', $lowStockCount, 'fa-exclamation-triangle', 'danger'],
            ['Pending Deliveries', $pendingDeliveries, 'fa-truck', 'warning'],
            ["Today's Average Sale", '₱'.number_format($averageSaleToday, 2), 'fa-chart-line', 'info'],
            ["This Month's Sales", '₱'.number_format($monthRevenue, 2), 'fa-coins', 'success'],
            ["Today's Completed Sales", $todayCompletedOrders, 'fa-receipt', 'primary'],
        ] as [$label, $value, $icon, $color])
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card border-left-{{ $color }} shadow h-100">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-uppercase text-{{ $color }} small fw-bold">{{ $label }}</div>
                            <div class="h4 mb-0">{{ is_numeric($value) ? number_format($value) : $value }}</div>
                        </div>
                        <i class="fas {{ $icon }} fa-2x text-muted"></i>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row">
        <div class="col-lg-4">
            <div class="card shadow">
                <div class="card-header"><strong>Today's Revenue</strong></div>
                <div class="card-body">
                    <div class="h3 mb-0">₱{{ number_format($todayRevenue, 2) }}</div>
                </div>
            </div>
            <div class="card shadow">
                <div class="card-body d-grid gap-2">
                    <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-primary">Manage Orders</a>
                    <a href="{{ route('admin.purchase-orders.index') }}" class="btn btn-outline-primary">Purchase Orders</a>
                    <a href="{{ route('admin.inventories.low_stock_alerts') }}" class="btn btn-outline-warning">View Low-Stock Alerts</a>
                    <a href="{{ route('admin.deliveries.monitoring') }}" class="btn btn-outline-primary">Monitor Deliveries</a>
                    <a href="{{ route('admin.sales_reports.index') }}" class="btn btn-outline-primary">Review Sales Reports</a>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card shadow">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Recent Orders</strong>
                    <a href="{{ route('admin.orders.index') }}">View all</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Order</th><th>Customer</th><th>Amount</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse($recentOrders as $order)
                            <tr>
                                <td><a href="{{ route('admin.orders.show', $order->order_id) }}">#{{ $order->order_id }}</a></td>
                                <td>{{ $order->customer?->full_name ?? 'N/A' }}</td>
                                <td>₱{{ number_format($order->total_amount, 2) }}</td>
                                <td>{{ $order->order_status }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-4">No orders found.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row align-items-start">
        <div class="col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header"><strong>Completed Sales Trend (Last 7 Days)</strong></div>
                <div class="card-body">
                    <div style="height: 260px; position: relative;">
                        <canvas id="managerSalesTrend" aria-label="Completed sales for the last seven days"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Recent Audit Activity</strong>
                    <a href="{{ route('admin.audit-logs.index') }}">View all</a>
                </div>
                <div class="list-group list-group-flush" style="max-height: 260px; overflow-y: auto; overscroll-behavior: contain;">
                    @forelse($recentAuditLogs as $log)
                        <div class="list-group-item text-break">
                            <div class="small text-muted">{{ $log->created_at->format('M d, Y h:i A') }} · {{ $log->actor_name }}</div>
                            <div>{{ $log->description }}</div>
                        </div>
                    @empty
                        <div class="list-group-item text-muted">No audit activity has been recorded yet.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const canvas = document.getElementById('managerSalesTrend');
    if (!canvas || typeof Chart === 'undefined') return;

    new Chart(canvas, {
        type: 'line',
        data: {
            labels: @json($salesChartData['labels']),
            datasets: [{
                label: 'Completed sales (₱)',
                data: @json($salesChartData['revenues']),
                borderColor: '#1cc88a',
                backgroundColor: 'rgba(28, 200, 138, 0.12)',
                fill: true,
                lineTension: 0.25
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { yAxes: [{ ticks: { beginAtZero: true } }] }
        }
    });
});
</script>
@endpush
